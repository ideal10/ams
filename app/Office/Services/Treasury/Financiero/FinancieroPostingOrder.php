<?php

namespace App\Office\Services\Treasury\Financiero;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use Illuminate\Database\Eloquent\Builder;

/**
 * The order one document's postings must reach Financiero in: voucher 0,
 * reversal 0, voucher 1, reversal 1... A reversal sent while its voucher may
 * still be on its way would find nothing to undo and leave the booking behind,
 * and a voucher sent before the previous reversal would be taken for the
 * booking about to be undone.
 *
 * Of an invoice's copies only the latest revision matters, and a payroll
 * sheet's audit lines go in the order things happened.
 */
class FinancieroPostingOrder
{
    /**
     * Minutes a voucher whose outcome is not known to be a booking may still be
     * running in Financiero (a timeout on this side does not stop it there).
     */
    public const IN_FLIGHT_MINUTES = FinancieroPosting::STALE_AFTER_MINUTES;

    /** Where a reversal stands once the booking is undone, by AMS or by hand. */
    private const UNDONE = [FinancieroPostingStatus::POSTED, FinancieroPostingStatus::RESOLVED, FinancieroPostingStatus::EXTERNAL];

    /**
     * Whether it must not go out any more: a voucher whose reversal was already
     * asked for, or a copy of an invoice that has a later revision.
     */
    public function isSuperseded(FinancieroPosting $posting): bool
    {
        return match ($posting->operation) {
            FinancieroPostingOperation::VOUCHER => $this->siblings($posting)
                ->where('operation', FinancieroPostingOperation::VOUCHER_REVERSAL)
                ->where('booking_cycle', '>=', $posting->booking_cycle)
                ->exists(),
            FinancieroPostingOperation::SYNC => $this->siblings($posting)
                ->where('booking_cycle', '>', $posting->booking_cycle)
                ->exists(),
            default => false,
        };
    }

    /**
     * Seconds until it may be sent: 0 when it may go now, null when it waits
     * for another posting to be done, however long that takes.
     */
    public function secondsToWait(FinancieroPosting $posting): ?int
    {
        if ($posting->operation === FinancieroPostingOperation::SYNC || $posting->operation === FinancieroPostingOperation::AUDIT) {
            $earlier = $this->siblings($posting)->where('booking_cycle', '<', $posting->booking_cycle)->pluck('status');

            // An earlier copy only has to be out of the way; an earlier audit line, written.
            $isInTheWay = fn (FinancieroPostingStatus $status): bool => $posting->operation === FinancieroPostingOperation::SYNC
                ? $status === FinancieroPostingStatus::PROCESSING
                : ! $status->isDone();

            return $earlier->contains($isInTheWay) ? null : 0;
        }

        if ($posting->operation === FinancieroPostingOperation::VOUCHER) {
            $reversal = $this->siblings($posting)
                ->where('operation', FinancieroPostingOperation::VOUCHER_REVERSAL)
                ->where('booking_cycle', '<', $posting->booking_cycle)
                ->orderByDesc('booking_cycle')
                ->first();

            return $reversal === null || in_array($reversal->status, self::UNDONE, true) ? 0 : null;
        }

        $voucher = $this->siblings($posting)
            ->where('operation', FinancieroPostingOperation::VOUCHER)
            ->where('booking_cycle', $posting->booking_cycle)
            ->first();

        if ($voucher?->last_attempted_at === null || $voucher->status === FinancieroPostingStatus::POSTED) {
            return 0;
        }

        return (int) max(0, ceil(now()->diffInSeconds($voucher->last_attempted_at->addMinutes(self::IN_FLIGHT_MINUTES), false)));
    }

    /**
     * The pending posting that comes right after this one, if any.
     */
    public function next(FinancieroPosting $posting): ?FinancieroPosting
    {
        if ($posting->operation === FinancieroPostingOperation::SYNC || $posting->operation === FinancieroPostingOperation::AUDIT) {
            return $this->siblings($posting)
                ->where('booking_cycle', '>', $posting->booking_cycle)
                ->where('direction', FinancieroPosting::OUT)
                ->where('status', FinancieroPostingStatus::PENDING)
                ->orderBy('booking_cycle')
                ->first();
        }

        $isVoucher = $posting->operation === FinancieroPostingOperation::VOUCHER;

        return $this->siblings($posting)
            ->where('operation', $isVoucher ? FinancieroPostingOperation::VOUCHER_REVERSAL : FinancieroPostingOperation::VOUCHER)
            ->where('booking_cycle', $isVoucher ? $posting->booking_cycle : $posting->booking_cycle + 1)
            ->where('direction', FinancieroPosting::OUT)
            ->where('status', FinancieroPostingStatus::PENDING)
            ->first();
    }

    /**
     * The other postings of its document. An invoice's copies go by its number,
     * which regular and authorized invoices share and which outlives its row.
     *
     * @return Builder<FinancieroPosting>
     */
    private function siblings(FinancieroPosting $posting): Builder
    {
        if ($posting->operation === FinancieroPostingOperation::SYNC) {
            return FinancieroPosting::query()->syncsOf((string) $posting->document_number)->whereKeyNot($posting->getKey());
        }

        return FinancieroPosting::query()
            ->where('postable_type', $posting->postable_type)
            ->where('postable_id', $posting->postable_id)
            ->whereKeyNot($posting->getKey());
    }
}
