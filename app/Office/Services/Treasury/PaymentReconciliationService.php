<?php

namespace App\Office\Services\Treasury;

use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Concerns\HasAnnulment;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
            $this->reinstateAnnulled($payable);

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
     * payer was still at the gateway), the money already moved, so the payment
     * stands and the annulment is undone.
     */
    private function reinstateAnnulled(Model $payable): void
    {
        if (! in_array(HasAnnulment::class, class_uses_recursive($payable), true)) {
            return;
        }

        $payable->refreshLocked();

        if ($payable->isAnnulled()) {
            $payable->reinstate();

            Log::warning('An annulled document was paid; its annulment was undone.', [
                'document_type' => $payable->getMorphClass(),
                'document_id' => $payable->getKey(),
                'consecutive' => $payable->consecutive,
            ]);
        }
    }

    /**
     * One of its payments was undone. It stays paid while another stands, and
     * Financiero is told either way: it may have opened its own copy again.
     */
    public function markUnpaid(Model $payable): void
    {
        DB::transaction(function () use ($payable): void {
            // Its lock first: payments of it that are undone at once are judged one after the other.
            $payable->newQueryWithoutScopes()->whereKey($payable->getKey())->lockForUpdate()->value($payable->getKeyName());

            if ($this->standingPayment($payable) === null) {
                $payable->forceFill(['paid_at' => null])->save();

                $this->propertyRecordsFor($payable)->whereNotNull('paid_at')->get()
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
        if ($payable instanceof Invoice || $payable instanceof AuthorizedInvoice) {
            $this->postings->sync($payable);
        }
    }

    private function propertyRecordsFor(Model $payable): Builder
    {
        $recordIds = method_exists($payable, 'assessments')
            ? $payable->assessments()->pluck('record_id')
            : collect();

        return PropertyRecord::whereIn('id', $recordIds);
    }
}
