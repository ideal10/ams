<?php

namespace App\Office\Services\Treasury\Financiero\Handlers;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeMessage;
use App\Office\Services\Financiero\Treasury\FinancieroIcaTaxPosting;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Financiero\FinancieroPostingUser;
use App\Office\Support\LocalDate;

/**
 * An ICA declaration's accrual (or, for a correction, the adjustment by the
 * difference against the version it replaces), a payment slip's receipt, and
 * the void of either. A slip whose payment is undone and recorded again is
 * booked again in its next cycle.
 */
class IcaTaxPostingHandler implements FinancieroPostingHandler
{
    public function __construct(
        private FinancieroIcaTaxPosting $posting,
        private FinancieroPostingUser $user,
    ) {}

    public function supports(FinancieroPosting $posting): bool
    {
        return in_array($posting->postable_type, [(new Declaration)->getMorphClass(), (new PaymentSlip)->getMorphClass()], true);
    }

    public function message(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): ?BridgeMessage
    {
        $document = $posting->loadPostable();

        if (! $document instanceof Declaration && ! $document instanceof PaymentSlip) {
            return null;
        }

        // The message names the document, its operation and its cycle by the key, also on a dry run of a posting that does not exist yet.
        $keyOf = fn (FinancieroPostingOperation $operation): string => FinancieroPostingRecorder::key((string) $posting->postable_type, (string) $posting->postable_id, $operation, $posting->booking_cycle);
        $key = $keyOf($posting->operation);
        $userDocument = $this->user->document($posting, $triggeredBy);

        if ($posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL) {
            return $this->posting->void(
                $document,
                $key,
                // Of its own cycle: by the time it goes out the document may be booked again.
                $keyOf(FinancieroPostingOperation::VOUCHER),
                // A slip does not keep when its payment was undone once it is paid again.
                LocalDate::of($document instanceof Declaration && $document->voided_at !== null ? $document->voided_at : $posting->created_at),
                $userDocument,
            );
        }

        // One undone before it went out has nothing to post; its void covers any partial post.
        return match (true) {
            $document instanceof PaymentSlip => $document->status === PaymentSlipStatus::PAID ? $this->posting->receipt($document, $key, $userDocument) : null,
            default => $document->status === DeclarationStatus::VOIDED ? null : $this->posting->declaration($document, $key, $userDocument),
        };
    }

    public function recordOutcome(FinancieroPosting $posting, BridgeAnswer $answer): void
    {
        // The posting log is the only record ICA keeps of its bookings.
    }
}
