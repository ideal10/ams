<?php

namespace App\Office\Services\Treasury;

use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Payment Reconciliation Service
 *
 * Single place responsible for flipping a payable document's (`Invoice`,
 * `AuthorizedInvoice`, ...) paid state. Shared by every payment channel —
 * cash-desk receipts (`PaymentReceipt`) today, electronic payments
 * (`ElectronicPayment`) as well — so "what does it mean for a document to be
 * paid" is defined once regardless of which channel paid it.
 *
 * A document's paid state must stay in sync with the `PropertyRecord`(s) its
 * assessments reference: `PropertyTaxCalculationContextResolver` skips
 * already-paid fiscal years via `PropertyRecord::paid_at`, so both sides are
 * updated together in one transaction.
 */
class PaymentReconciliationService
{
    public function __construct(private FinancieroPostingRecorder $postings) {}

    public function markPaid(Model $payable): void
    {
        DB::transaction(function () use ($payable): void {
            $this->suspendAnnulment($payable);

            $paidAt = $payable->paid_at ?? now();

            $payable->forceFill(['paid_at' => $paidAt])->save();

            // Per model (not a bulk query) so each record's paid_at change reaches the audit trail.
            // A settled record already ended its debt, so a payment never overwrites that cause.
            $this->propertyRecordsFor($payable)->outstanding()->get()
                ->each(fn (PropertyRecord $record) => $record->update(['paid_at' => $paidAt]));

            $this->syncFinancieroLiquidation($payable);
        });
    }

    /**
     * A paid document is never annulled. When the annulment came first (the
     * payer was still at the gateway, or the cash desk's receipt was on its
     * way), the money already moved, so the payment stands. The annulment is
     * in force again if that payment is undone.
     */
    private function suspendAnnulment(Model $payable): void
    {
        if (! $this->isInvoice($payable)) {
            return;
        }

        $payable->refreshLocked();

        if ($payable->isAnnulled()) {
            $payable->suspendAnnulment();

            Log::warning('An annulled document was paid; its annulment was undone.', [
                'document_type' => $payable->getMorphClass(),
                'document_id' => $payable->getKey(),
                'consecutive' => $payable->consecutive,
            ]);
        }
    }

    /**
     * One of its payments was undone. It stays paid while another stands. With
     * none it is owed again, or annulled, if it was before a payment undid that.
     * Financiero is told either way: it may have opened its own copy again.
     */
    public function markUnpaid(Model $payable): void
    {
        DB::transaction(function () use ($payable): void {
            // Its lock first: payments of it that are undone at once are judged one after the other.
            $this->isInvoice($payable)
                ? $payable->refreshLocked()
                : $payable->newQueryWithoutScopes()->whereKey($payable->getKey())->lockForUpdate()->value($payable->getKeyName());

            if ($this->standingPayment($payable) === null) {
                $this->isInvoice($payable) ? $payable->saveUnpaid() : $payable->forceFill(['paid_at' => null])->save();

                $this->propertyRecordsFor($payable)->whereNotNull('paid_at')->get()
                    ->diff($this->recordsPaidByOthers($payable))
                    ->each(fn (PropertyRecord $record) => $record->update(['paid_at' => null]));
            }

            $this->syncFinancieroLiquidation($payable);
        });
    }

    /**
     * The payment that keeps a document paid: its cash receipt, or else its
     * online payment. Null when neither stands, as in a document paid before
     * AMS kept them. Read under a lock, so one just recorded or undone counts.
     */
    public function standingPayment(Model $payable): PaymentReceipt|ElectronicPayment|null
    {
        $paying = fn (Builder $query): Builder => $query
            ->where('payable_type', $payable->getMorphClass())
            ->where('payable_id', $payable->getKey())
            ->lockForUpdate();

        return $paying(PaymentReceipt::query())->whereNull('reversed_at')->latest('consecutive')->first()
            ?? $paying(ElectronicPayment::query())->where('status', TransactionStatus::SUCCEEDED)->first();
    }

    /**
     * Financiero still reads an invoice's paid state from its own copy of it
     * (transitional, see `FinancieroPropertyTaxLiquidation`).
     */
    private function syncFinancieroLiquidation(Model $payable): void
    {
        if ($this->isInvoice($payable)) {
            $this->postings->sync($payable);
        }
    }

    private function isInvoice(Model $payable): bool
    {
        return $payable instanceof Invoice || $payable instanceof AuthorizedInvoice;
    }

    /**
     * The records of its years that another paid document covers as well: what
     * replaced an annulled invoice, say.
     *
     * @return Collection<int, PropertyRecord>
     */
    private function recordsPaidByOthers(Model $payable): Collection
    {
        $covers = fn (Builder $assessments): Builder => $assessments->whereIn('record_id', $this->propertyRecordsFor($payable)->select('id'));

        return collect([Invoice::class, AuthorizedInvoice::class, Agreement::class])
            ->flatMap(fn (string $model): Collection => $model::query()->whereNotNull('paid_at')->whereHas('assessments', $covers)->with('assessments.record')->get())
            ->reject(fn (Model $document): bool => $document->is($payable))
            ->flatMap(fn (Model $document): Collection => $document->assessments->pluck('record'))
            ->filter();
    }

    private function propertyRecordsFor(Model $payable): Builder
    {
        $recordIds = method_exists($payable, 'assessments')
            ? $payable->assessments()->pluck('record_id')
            : collect();

        return PropertyRecord::whereIn('id', $recordIds);
    }
}
