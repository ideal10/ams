<?php

namespace App\Office\Services\Treasury\Financiero;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\HumanResources\PayrollSheet;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Services\Financiero\Bridge\Messages\IcaElectronicPaymentVoucher;
use App\Office\Services\Financiero\Bridge\Messages\IcaTaxPosting;
use App\Office\Services\Financiero\Bridge\Messages\IcaTaxPostingReceipt;
use App\Office\Services\Financiero\Bridge\Messages\InvoiceSync;
use App\Office\Services\Financiero\Bridge\Messages\InvoiceSyncDeleted;
use App\Office\Services\Financiero\Bridge\Messages\PayrollSheetAudit;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Writes the Financiero posting log. Called inside the transaction that
 * records the payment, settlement or document, so the posting exists exactly
 * when the document does (an outbox): the queue job is only dispatched once
 * that transaction commits, and a lost job is picked up again by
 * `BridgeMaintenance`.
 *
 * A posting is keyed by its postable, its operation and its booking cycle: a
 * voucher starts a new cycle once the previous one was reversed, and a reversal
 * shares its voucher's. Asking twice for the same booking returns the first
 * posting, while a voucher after a reversal (a restored settlement, a payment
 * that succeeds again) gets a new one. `FinancieroPostingOrder` keeps them in
 * order on their way out.
 *
 * An invoice's copy (`sync()`) is keyed by its number and a revision instead.
 */
class FinancieroPostingRecorder
{
    /**
     * A booking AMS sends: queued, then sent by `ProcessFinancieroPosting`.
     */
    public function queue(Model $postable, FinancieroPostingOperation $operation, ?Transaction $transaction = null): FinancieroPosting
    {
        $cycle = $this->nextCycle($postable, $operation);

        $posting = $this->firstOrCreate($postable, $operation, $cycle, [
            'status' => FinancieroPostingStatus::PENDING,
            'transaction_id' => $transaction?->id,
        ]);

        // A voucher skipped because its document was annulled before it went out is due again once the document is restored.
        if ($posting->status === FinancieroPostingStatus::SKIPPED) {
            $posting->update([
                'status' => FinancieroPostingStatus::PENDING,
                'transaction_id' => $transaction->id ?? $posting->transaction_id,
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
     * Books again what AMS has for booked and Financiero has not, as staff
     * approve: `queue()` would return the posting there is, untouched.
     *
     * @param  int|null  $reversedCycle  the cycle Financiero has it reversed in, or staff there annulled its voucher: that ends the cycle, so it takes the next one. Null when Financiero has nothing of it
     * @param  string  $reason  why, kept on the posting
     * @param  OfficeUser  $user  who approved it
     * @return FinancieroPosting|null null when it is not for booked any more
     */
    public function rebook(Model $postable, ?int $reversedCycle, string $reason, OfficeUser $user): ?FinancieroPosting
    {
        return DB::transaction(function () use ($postable, $reversedCycle, $reason, $user): ?FinancieroPosting {
            $voucher = $this->latest($postable, FinancieroPostingOperation::VOUCHER);
            $voucher = $voucher === null ? null : FinancieroPosting::query()->whereKey($voucher->id)->lockForUpdate()->firstOrFail();
            $isWithdrawn = $voucher !== null && $this->latest($postable, FinancieroPostingOperation::VOUCHER_REVERSAL)?->booking_cycle === $voucher->booking_cycle;

            if ($voucher?->isRebookable() !== true || $isWithdrawn) {
                return null;
            }

            if ($reversedCycle === null) {
                return $this->sendAgain($voucher, $reason, $user);
            }

            if ($voucher->status === FinancieroPostingStatus::FAILED) {
                $voucher->update(['status' => FinancieroPostingStatus::SKIPPED]);
            }

            // Later than the voucher's when AMS comes from a backup.
            $this->firstOrCreate($postable, FinancieroPostingOperation::VOUCHER_REVERSAL, max($voucher->booking_cycle, $reversedCycle), [
                'status' => FinancieroPostingStatus::EXTERNAL,
                'posted_at' => now(),
                'financiero_reference' => ['source' => 'financiero'],
                'last_error' => $reason,
            ]);

            $next = $this->queue($postable, FinancieroPostingOperation::VOUCHER, $voucher->transaction);
            $next->update(['requested_by' => $user->id]);

            return $next;
        });
    }

    /**
     * Undoes again what AMS has for undone and still counts in Financiero.
     *
     * @param  int  $cycle  the booking cycle Financiero has it in
     * @param  string  $reason  why, kept on the posting
     * @param  OfficeUser  $user  who approved it
     */
    public function reverseAgain(Model $postable, int $cycle, string $reason, OfficeUser $user): FinancieroPosting
    {
        return DB::transaction(function () use ($postable, $cycle, $reason, $user): FinancieroPosting {
            $cycle = max($cycle, $this->nextCycle($postable, FinancieroPostingOperation::VOUCHER_REVERSAL));
            // A new one is as the ones AMS has for done: sent again.
            $reversal = $this->firstOrCreate($postable, FinancieroPostingOperation::VOUCHER_REVERSAL, $cycle, ['status' => FinancieroPostingStatus::POSTED]);
            $reversal = FinancieroPosting::query()->whereKey($reversal->id)->lockForUpdate()->firstOrFail();

            return $reversal->status->isDone() ? $this->sendAgain($reversal, $reason, $user) : $reversal;
        });
    }

    /**
     * Brings the copy Financiero keeps of an invoice in line with it. Called
     * after every change Financiero must see (issued, paid, annulled...), in
     * its transaction. The copy is built when it goes out, so a revision that
     * has not left yet covers this change too; otherwise it gets the next one,
     * and the earlier ones are called off.
     *
     * @param  int  $atLeast  the lowest revision it may take
     */
    public function sync(Invoice|AuthorizedInvoice $invoice, int $atLeast = 1): FinancieroPosting
    {
        return DB::transaction(function () use ($invoice, $atLeast): FinancieroPosting {
            // Changes made to one invoice at once take their revisions one after the other.
            $invoice->newQueryWithoutScopes()->whereKey($invoice->getKey())->lockForUpdate()->value($invoice->getKeyName());

            return $this->nextRevision((string) $invoice->consecutive, $atLeast, [
                'type' => InvoiceSync::TYPE,
                'postable_type' => $invoice->getMorphClass(),
                'postable_id' => $invoice->getKey(),
            ]);
        });
    }

    /**
     * The same for whatever invoice holds a number now, or for one that was
     * deleted, whose copy is annulled.
     */
    public function syncNumber(int $consecutive, int $atLeast = 1): FinancieroPosting
    {
        $invoice = InvoiceSeries::findByConsecutive($consecutive, withAnnulled: true);

        if ($invoice !== null) {
            return $this->sync($invoice, $atLeast);
        }

        return DB::transaction(function () use ($consecutive, $atLeast): FinancieroPosting {
            $latest = $this->latestSync((string) $consecutive);

            return $this->nextRevision((string) $consecutive, $atLeast, [
                'type' => InvoiceSyncDeleted::TYPE,
                'postable_type' => $latest?->postable_type,
                'postable_id' => $latest?->postable_id,
            ]);
        });
    }

    /**
     * Sends again the copies of a property's invoices that were refused for
     * having nobody to pay them, once an owner is saved. A Financiero from
     * before the contract does not say why it refused, so what was sent tells.
     */
    public function syncRefusedForNoPayer(string $propertyId): void
    {
        foreach ([Invoice::class, AuthorizedInvoice::class] as $model) {
            FinancieroPosting::query()
                ->where('status', FinancieroPostingStatus::FAILED)
                ->where('operation', FinancieroPostingOperation::SYNC)
                ->where('postable_type', (new $model)->getMorphClass())
                ->whereIn('postable_id', $model::query()->where('property_id', $propertyId)->select('id'))
                ->whereNull('payload->payer_identification')
                ->get()
                ->each(fn (FinancieroPosting $posting) => $this->syncNumber((int) $posting->document_number));
        }
    }

    /**
     * The audit line of a payroll sheet uploaded or voided, for Financiero,
     * which keeps the audit trail of Human Resources.
     */
    public function audit(PayrollSheet $payrollSheet, string $action, ?string $username, ?string $ip): FinancieroPosting
    {
        $cycle = $action === PayrollSheetAudit::VOID ? 1 : 0;

        $posting = $this->firstOrCreate($payrollSheet, FinancieroPostingOperation::AUDIT, $cycle, [
            'status' => FinancieroPostingStatus::PENDING,
            'payload' => new PayrollSheetAudit(
                accion: $action,
                payrollSheetId: (int) $payrollSheet->getKey(),
                username: (string) $username,
                ip: (string) $ip,
                occurredAt: now()->setTimezone(config('app.user_timezone'))->toIso8601String(),
            )->body(),
        ]);

        if ($posting->wasRecentlyCreated) {
            ProcessFinancieroPosting::dispatch($posting)->afterCommit();
        }

        return $posting;
    }

    /**
     * A booking asked for by a job queued before the posting log existed. The
     * backfill may have rebuilt its posting meanwhile from columns that did not
     * know the job was still to run; such a posting has no attempts on record,
     * and is sent whatever status it was given. The job may have sent it before.
     */
    public function queueFromLegacyJob(Model $postable, FinancieroPostingOperation $operation): FinancieroPosting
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
     * @param  FinancieroPosting|null  $message  the message that told of it: the booking's posting, instead of a new one
     */
    public function external(Model $postable, array $reference, ?Transaction $transaction = null, ?FinancieroPosting $message = null): FinancieroPosting
    {
        if ($message !== null) {
            $message->pointTo($postable)->update(['financiero_reference' => $reference]);

            return $message;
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
    public function manual(Model $postable, string $purpose, array $reference = [], ?Transaction $transaction = null): FinancieroPosting
    {
        $key = self::key($postable->getMorphClass(), (string) $postable->getKey(), FinancieroPostingOperation::MANUAL_BOOKING, $purpose);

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
     * The idempotency key of a booking of the document.
     *
     * @param  int|string  $cycle  the booking cycle, or the purpose of a booking by hand
     */
    public static function key(string $postableType, string $postableId, FinancieroPostingOperation $operation, int|string $cycle): string
    {
        return "{$postableType}:{$postableId}:{$operation->value}:{$cycle}";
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
     * The invoice number's posting that takes a change: its latest revision
     * while that has not left, or else a new one. The job claims a posting
     * under the lock taken here, so it reads the invoice only once this change
     * is committed, or it started before and this change gets a new revision.
     *
     * @param  array<string, mixed>  $attributes  which message it is and whose
     */
    private function nextRevision(string $documentNumber, int $atLeast, array $attributes): FinancieroPosting
    {
        $latest = $this->latestSync($documentNumber);

        do {
            $latest = $latest === null ? null : FinancieroPosting::query()->whereKey($latest->id)->lockForUpdate()->firstOrFail();

            if ($latest !== null
                && $latest->status === FinancieroPostingStatus::PENDING
                && $latest->attempts === 0
                && ! $latest->may_be_booked
                && $latest->type === $attributes['type']
                && $latest->booking_cycle >= $atLeast) {
                return $latest;
            }

            $revision = max($atLeast, ($latest->booking_cycle ?? 0) + 1);

            $posting = $this->firstOrCreateByKey("invoice:{$documentNumber}:sync:{$revision}", [
                'status' => FinancieroPostingStatus::PENDING,
                'operation' => FinancieroPostingOperation::SYNC,
                'document_number' => $documentNumber,
                'booking_cycle' => $revision,
                ...$attributes,
            ]);

            // Another change took this revision first.
            $latest = $posting;
        } while (! $posting->wasRecentlyCreated);

        FinancieroPosting::query()
            ->syncsOf($documentNumber)
            ->where('booking_cycle', '<', $revision)
            ->whereIn('status', [FinancieroPostingStatus::PENDING, FinancieroPostingStatus::WAITING, FinancieroPostingStatus::FAILED])
            ->update(['status' => FinancieroPostingStatus::SKIPPED]);

        ProcessFinancieroPosting::dispatch($posting)->afterCommit();

        return $posting;
    }

    /**
     * What Financiero is known not to have goes out as new, built again.
     */
    private function sendAgain(FinancieroPosting $posting, string $reason, OfficeUser $user): FinancieroPosting
    {
        $posting->update([
            'status' => FinancieroPostingStatus::PENDING,
            'may_be_booked' => false,
            'payload' => null,
            'content_hash' => null,
            'next_attempt_at' => null,
            'first_failed_at' => null,
            'error_code' => null,
            'last_error' => $reason,
            'requested_by' => $user->id,
        ]);

        ProcessFinancieroPosting::dispatch($posting)->afterCommit();

        return $posting;
    }

    private function latestSync(string $documentNumber): ?FinancieroPosting
    {
        return FinancieroPosting::query()->syncsOf($documentNumber)->orderByDesc('booking_cycle')->first();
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
        return $this->firstOrCreateByKey($key ?? self::key($postable->getMorphClass(), (string) $postable->getKey(), $operation, $cycle), [
            'type' => $this->type($postable, $operation),
            // A cash-desk receipt is told by Financiero, which booked it.
            'direction' => $postable instanceof PaymentReceipt ? FinancieroPosting::IN : FinancieroPosting::OUT,
            'document_number' => $postable->getAttribute('consecutive'),
            'postable_type' => $postable->getMorphClass(),
            'postable_id' => $postable->getKey(),
            'operation' => $operation,
            'booking_cycle' => $cycle,
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function firstOrCreateByKey(string $key, array $attributes): FinancieroPosting
    {
        $existing = FinancieroPosting::query()->where('idempotency_key', $key)->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return FinancieroPosting::query()->create(['idempotency_key' => $key, 'direction' => FinancieroPosting::OUT, 'requested_by' => auth('office')->id(), ...$attributes]);
        } catch (UniqueConstraintViolationException) {
            // A locking read: the row may be newer than this transaction's snapshot.
            return FinancieroPosting::query()->where('idempotency_key', $key)->lockForUpdate()->firstOrFail();
        }
    }

    /**
     * The message's name in the contract. An electronic payment of an ICA
     * liquidation has its own voucher, and shares the reversal. What an ICA
     * declaration books, corrects or voids is one message, and so is the void
     * of a payment slip's receipt.
     */
    private function type(Model $postable, FinancieroPostingOperation $operation): string
    {
        return match (true) {
            $postable instanceof PaymentReceipt => 'payment_receipt',
            $postable instanceof PaymentSlip && $operation === FinancieroPostingOperation::VOUCHER => IcaTaxPostingReceipt::TYPE,
            $postable instanceof Declaration, $postable instanceof PaymentSlip => IcaTaxPosting::TYPE,
            $operation === FinancieroPostingOperation::VOUCHER
                && $postable instanceof ElectronicPayment
                && $postable->payable_type === (new IcaPayment)->getMorphClass() => IcaElectronicPaymentVoucher::TYPE,
            default => $postable->getMorphClass().'_'.$operation->value,
        };
    }
}
