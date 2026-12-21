<?php

namespace App\Office\Services\Treasury\Financiero;

use App\Enums\TenantFeature;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Jobs\Treasury\PostAgreementPaymentVoucher;
use App\Office\Jobs\Treasury\PostElectronicPaymentVoucher;
use App\Office\Jobs\Treasury\PostSettlementVoucher;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Writes the Financiero posting log. Called inside the transaction that
 * records the payment or settlement, so the posting exists exactly when the
 * payment does (an outbox): the queue job is only dispatched once that
 * transaction commits, and a lost job is picked up again by
 * `treasury:dispatch-stalled-postings`.
 *
 * A posting is keyed by its postable, its operation and its booking cycle: a
 * voucher starts a new cycle once the previous one was reversed, and a reversal
 * shares its voucher's. Asking twice for the same booking returns the first
 * posting, while a voucher after a reversal (a restored settlement, a payment
 * that succeeds again) gets a new one. `FinancieroPostingOrder` keeps them in
 * order on their way out.
 *
 * While the tenant has the posting log off (`TenantFeature::FinancieroPostingLog`)
 * nothing is written: bookings go out through the per-document jobs, as they
 * did before the log, and the methods return null. While its Financiero is not
 * on the `main` line (`TenantFeature::FinancieroMainLine`), the bookings that
 * line alone can take (reversing an electronic payment, booking one again after
 * that) are left to staff as manual bookings.
 */
class FinancieroPostingRecorder
{
    /**
     * A booking AMS sends: queued, then sent by `ProcessFinancieroPosting`.
     */
    public function queue(Model $postable, FinancieroPostingOperation $operation, ?Transaction $transaction = null): ?FinancieroPosting
    {
        if (! TenantFeature::FinancieroPostingLog->active()) {
            $this->dispatchLegacyJob($postable, $operation);

            return null;
        }

        $cycle = $this->nextCycle($postable, $operation);

        if ($this->needsMainLine($postable, $operation, $cycle)) {
            return $this->manual($postable, $operation->value.':'.$cycle, ['booking_cycle' => $cycle], $transaction);
        }

        $posting = $this->firstOrCreate($postable, $operation, $cycle, [
            'status' => FinancieroPostingStatus::PENDING,
            'transaction_id' => $transaction?->id,
        ]);

        // A voucher skipped because its document was annulled before it went out is due again once the document is restored.
        if ($posting->status === FinancieroPostingStatus::SKIPPED) {
            $posting->update(['status' => FinancieroPostingStatus::PENDING]);
        } elseif (! $posting->wasRecentlyCreated) {
            return $posting;
        }

        ProcessFinancieroPosting::dispatch($posting)->afterCommit();

        return $posting;
    }

    /**
     * Undoes the postable's booking: called, inside the transaction that
     * withdraws it, when a payment is reversed or a document annulled. A voucher
     * that never started is called off and needs no reversal; one that may have
     * reached Financiero gets a reversal, which waits until that voucher can no
     * longer be on its way.
     *
     * @param  bool  $bookedBeforeLog  whether a postable with no voucher posting may have been booked anyway, before the posting log
     * @return FinancieroPosting|null the reversal, or null when there is nothing to undo
     */
    public function withdraw(Model $postable, bool $bookedBeforeLog = false): ?FinancieroPosting
    {
        if (! TenantFeature::FinancieroPostingLog->active()) {
            if ($bookedBeforeLog) {
                $this->dispatchLegacyJob($postable, FinancieroPostingOperation::VOUCHER_REVERSAL);
            }

            return null;
        }

        return DB::transaction(function () use ($postable, $bookedBeforeLog): ?FinancieroPosting {
            $voucher = $this->latest($postable, FinancieroPostingOperation::VOUCHER);

            if ($voucher === null) {
                return $bookedBeforeLog ? $this->queue($postable, FinancieroPostingOperation::VOUCHER_REVERSAL) : null;
            }

            // The job claims a posting under this same lock, so it either started before and is seen here, or never starts.
            $voucher = FinancieroPosting::query()->whereKey($voucher->id)->lockForUpdate()->firstOrFail();

            if (! $voucher->mayHaveReachedFinanciero()) {
                if ($voucher->status === FinancieroPostingStatus::PENDING) {
                    $voucher->update(['status' => FinancieroPostingStatus::SKIPPED]);
                }

                return null;
            }

            if (in_array($voucher->status, [FinancieroPostingStatus::PENDING, FinancieroPostingStatus::FAILED], true)) {
                $voucher->update(['status' => FinancieroPostingStatus::SKIPPED]);
            }

            return $this->queue($postable, FinancieroPostingOperation::VOUCHER_REVERSAL);
        });
    }

    /**
     * A booking asked for by a job queued before the posting log existed. The
     * backfill may have rebuilt its posting meanwhile from columns that did not
     * know the job was still to run; such a posting has no attempts on record,
     * and is sent whatever status it was given.
     */
    public function queueFromLegacyJob(Model $postable, FinancieroPostingOperation $operation): ?FinancieroPosting
    {
        $rebuilt = DB::transaction(function () use ($postable, $operation): ?FinancieroPosting {
            $posting = $this->latest($postable, $operation);
            $posting = $posting === null ? null : FinancieroPosting::query()->whereKey($posting->id)->lockForUpdate()->first();

            if ($posting === null
                || ! in_array($posting->status, [FinancieroPostingStatus::EXTERNAL, FinancieroPostingStatus::POSTED, FinancieroPostingStatus::FAILED], true)
                || $posting->attemptLog()->exists()) {
                return null;
            }

            $posting->update(['status' => FinancieroPostingStatus::PENDING]);

            return $posting;
        });

        if ($rebuilt === null) {
            return $this->queue($postable, $operation);
        }

        ProcessFinancieroPosting::dispatch($rebuilt)->afterCommit();

        return $rebuilt;
    }

    /**
     * A booking Financiero made first (a cash-desk receipt), with what it was booked as.
     *
     * @param  array<string, mixed>  $reference
     */
    public function external(Model $postable, array $reference, ?Transaction $transaction = null): ?FinancieroPosting
    {
        if (! TenantFeature::FinancieroPostingLog->active()) {
            return null;
        }

        return $this->firstOrCreate($postable, FinancieroPostingOperation::VOUCHER, $this->nextCycle($postable, FinancieroPostingOperation::VOUCHER), [
            'status' => FinancieroPostingStatus::EXTERNAL,
            'transaction_id' => $transaction?->id,
            'financiero_reference' => $reference,
            'posted_at' => now(),
        ]);
    }

    /**
     * A booking Financiero has no endpoint for, which staff must make by hand.
     *
     * @param  string  $purpose  what must be booked, e.g. `booking`; part of the key
     * @param  array<string, mixed>  $reference  what staff need to find it in Financiero
     */
    public function manual(Model $postable, string $purpose, array $reference = [], ?Transaction $transaction = null): ?FinancieroPosting
    {
        if (! TenantFeature::FinancieroPostingLog->active()) {
            return null;
        }

        $key = sprintf('%s:%s:%s:%s', $postable->getMorphClass(), $postable->getKey(), FinancieroPostingOperation::MANUAL_BOOKING->value, $purpose);

        return $this->firstOrCreate($postable, FinancieroPostingOperation::MANUAL_BOOKING, 0, [
            'status' => FinancieroPostingStatus::MANUAL_REQUIRED,
            'transaction_id' => $transaction?->id,
            'financiero_reference' => $reference === [] ? null : $reference,
        ], $key);
    }

    /**
     * A posting whose outcome is already known, for postings rebuilt from
     * the sync columns AMS kept before the posting log. Nothing is queued.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function adopt(Model $postable, FinancieroPostingOperation $operation, FinancieroPostingStatus $status, array $attributes = []): FinancieroPosting
    {
        return $this->firstOrCreate($postable, $operation, $this->nextCycle($postable, $operation), ['status' => $status, ...$attributes]);
    }

    /**
     * The postable's latest posting of the operation, if any.
     */
    public function latest(Model $postable, FinancieroPostingOperation $operation): ?FinancieroPosting
    {
        return FinancieroPosting::query()
            ->where('postable_type', $postable->getMorphClass())
            ->where('postable_id', $postable->getKey())
            ->where('operation', $operation)
            ->orderByDesc('booking_cycle')
            ->latest('id')
            ->first();
    }

    /**
     * Whether the booking needs a Financiero on its `main` line, which the
     * tenant's is not: an electronic payment's reversal, or its voucher again
     * after one (Financiero `master` would answer it as already booked).
     */
    private function needsMainLine(Model $postable, FinancieroPostingOperation $operation, int $cycle): bool
    {
        return $postable instanceof ElectronicPayment
            && ($operation === FinancieroPostingOperation::VOUCHER_REVERSAL || $cycle > 0)
            && ! TenantFeature::FinancieroMainLine->active();
    }

    /**
     * Books the way AMS did before the posting log: one job per document,
     * with its outcome kept on the document's own columns. An electronic
     * payment's reversal had no job; it is only logged, as it was then.
     */
    private function dispatchLegacyJob(Model $postable, FinancieroPostingOperation $operation): void
    {
        $reversal = $operation === FinancieroPostingOperation::VOUCHER_REVERSAL;

        match (true) {
            $postable instanceof ElectronicPayment && $reversal => Log::warning('Electronic payment left SUCCEEDED; its Financiero voucher is not reversed.', [
                'electronic_payment_id' => $postable->id,
            ]),
            $postable instanceof ElectronicPayment => PostElectronicPaymentVoucher::dispatch($postable)->afterCommit(),
            $postable instanceof AgreementPayment => PostAgreementPaymentVoucher::dispatch($postable, reversal: $reversal)->afterCommit(),
            $postable instanceof Forgiveness, $postable instanceof Exemption => PostSettlementVoucher::dispatch($postable, reversal: $reversal)->afterCommit(),
            default => null,
        };
    }

    /**
     * The cycle a new posting of the operation belongs to.
     */
    private function nextCycle(Model $postable, FinancieroPostingOperation $operation): int
    {
        if ($operation === FinancieroPostingOperation::VOUCHER_REVERSAL) {
            return $this->latest($postable, FinancieroPostingOperation::VOUCHER)->booking_cycle ?? 0;
        }

        $reversal = $this->latest($postable, FinancieroPostingOperation::VOUCHER_REVERSAL);

        return $reversal === null ? 0 : $reversal->booking_cycle + 1;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function firstOrCreate(Model $postable, FinancieroPostingOperation $operation, int $cycle, array $attributes, ?string $key = null): FinancieroPosting
    {
        $key ??= sprintf('%s:%s:%s:%d', $postable->getMorphClass(), $postable->getKey(), $operation->value, $cycle);

        $existing = FinancieroPosting::query()->where('idempotency_key', $key)->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return FinancieroPosting::query()->create([
                'postable_type' => $postable->getMorphClass(),
                'postable_id' => $postable->getKey(),
                'operation' => $operation,
                'booking_cycle' => $cycle,
                'idempotency_key' => $key,
                ...$attributes,
            ]);
        } catch (UniqueConstraintViolationException) {
            // A locking read: the row may be newer than this transaction's snapshot.
            return FinancieroPosting::query()->where('idempotency_key', $key)->lockForUpdate()->firstOrFail();
        }
    }
}
