<?php

namespace App\Private\Services\Treasury;

use App\Private\Jobs\Treasury\SyncPropertyTaxLiquidation;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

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
    public function markPaid(Model $payable): void
    {
        DB::transaction(function () use ($payable): void {
            $paidAt = $payable->paid_at ?? now();

            $payable->forceFill(['paid_at' => $paidAt])->save();

            // Per model (not a bulk query) so each record's paid_at change reaches the audit trail.
            // A settled record already ended its debt, so a payment never overwrites that cause.
            $this->propertyRecordsFor($payable)->outstanding()->get()
                ->each(fn (PropertyRecord $record) => $record->update(['paid_at' => $paidAt]));

            $this->syncFinancieroLiquidation($payable);
        });
    }

    public function markUnpaid(Model $payable): void
    {
        DB::transaction(function () use ($payable): void {
            $payable->forceFill(['paid_at' => null])->save();

            $this->propertyRecordsFor($payable)->whereNotNull('paid_at')->get()
                ->each(fn (PropertyRecord $record) => $record->update(['paid_at' => null]));

            $this->syncFinancieroLiquidation($payable);
        });
    }

    /**
     * Financiero still reads an invoice's paid state from its mirrored
     * liquidation (transitional, see `FinancieroPropertyTaxLiquidation`).
     */
    private function syncFinancieroLiquidation(Model $payable): void
    {
        if ($payable instanceof Invoice || $payable instanceof AuthorizedInvoice) {
            SyncPropertyTaxLiquidation::dispatch($payable->consecutive)->afterCommit();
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
