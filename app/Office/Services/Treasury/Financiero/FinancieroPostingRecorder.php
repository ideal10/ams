<?php

namespace App\Office\Services\Treasury\Financiero;

use App\Enums\TenantFeature;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Jobs\Treasury\PostAgreementPaymentVoucher;
use App\Office\Jobs\Treasury\PostElectronicPaymentVoucher;
use App\Office\Jobs\Treasury\PostSettlementVoucher;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Services\Financiero\Bridge\Messages\IcaElectronicPaymentVoucher;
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
 * did before the log, and the methods return null.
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

        $posting = $this->firstOrCreate($postable, $operation, $cycle, [
            'status' => FinancieroPostingStatus::PENDING,
            'transaction_id' => $transaction?->id,
        ]);

        // A voucher skipped because its document was annulled before it went out is due again once the document is restored.
        if ($posting->status === FinancieroPostingStatus::SKIPPED) {
            $posting->update([
                'status' => FinancieroPostingStatus::PENDING,
                'next_attempt_at' => null,
                'first_failed_at' => null,
                'error_code' => null,
                'last_error' => null,
                'requested_by' => auth('office')->id(),
            ]);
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
     * longer be on its way. One staff booked by hand must be undone by hand.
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

            if ($voucher->status === FinancieroPostingStatus::RESOLVED) {
                return $this->firstOrCreate($postable, FinancieroPostingOperation::VOUCHER_REVERSAL, $voucher->booking_cycle, [
                    'status' => FinancieroPostingStatus::MANUAL_REQUIRED,
                    'financiero_reference' => $voucher->financiero_reference,
                ]);
            }

            $needsReversal = $voucher->mayHaveReachedFinanciero();

            if (in_array($voucher->status, [FinancieroPostingStatus::PENDING, FinancieroPostingStatus::WAITING, FinancieroPostingStatus::FAILED], true)) {
                $voucher->update(['status' => FinancieroPostingStatus::SKIPPED]);
            }

            return $needsReversal ? $this->queue($postable, FinancieroPostingOperation::VOUCHER_REVERSAL) : null;
        });
    }

    /**
     * A booking asked for by a job queued before the posting log existed. The
     * backfill may have rebuilt its posting meanwhile from columns that did not
     * know the job was still to run; such a posting has no attempts on record,
     * and is sent whatever status it was given. The job may have sent it before.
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

            $posting->update(['status' => FinancieroPostingStatus::PENDING, 'next_attempt_at' => null, 'may_be_booked' => true]);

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
     * the sync columns AMS kept before the posting log. Nothing is queued. A
     * failure of back then says neither its kind nor whether it was booked.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function adopt(Model $postable, FinancieroPostingOperation $operation, FinancieroPostingStatus $status, array $attributes = []): FinancieroPosting
    {
        return $this->firstOrCreate($postable, $operation, $this->nextCycle($postable, $operation), [
            'status' => $status,
            ...($status === FinancieroPostingStatus::FAILED ? ['error_code' => 'data.unclassified', 'may_be_booked' => true] : []),
            ...$attributes,
        ]);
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
                'type' => $this->type($postable, $operation),
                // A cash-desk receipt is told by Financiero, which booked it.
                'direction' => $postable instanceof PaymentReceipt ? 'in' : 'out',
                'document_number' => $postable->getAttribute('consecutive'),
                'requested_by' => auth('office')->id(),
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

    /**
     * The message's name in the contract. An electronic payment of an ICA
     * liquidation has its own voucher, and shares the reversal.
     */
    private function type(Model $postable, FinancieroPostingOperation $operation): string
    {
        return match (true) {
            $postable instanceof PaymentReceipt => 'payment_receipt',
            $operation === FinancieroPostingOperation::VOUCHER
                && $postable instanceof ElectronicPayment
                && $postable->payable_type === (new IcaPayment)->getMorphClass() => IcaElectronicPaymentVoucher::TYPE,
            default => $postable->getMorphClass().'_'.$operation->value,
        };
    }
}
