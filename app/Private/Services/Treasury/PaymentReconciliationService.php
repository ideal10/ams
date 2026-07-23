<?php

namespace App\Private\Services\Treasury;

use App\Private\Models\Treasury\PropertyRecord;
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

            $this->propertyRecordsFor($payable)->whereNull('paid_at')->update(['paid_at' => $paidAt]);
        });
    }

    public function markUnpaid(Model $payable): void
    {
        DB::transaction(function () use ($payable): void {
            $payable->forceFill(['paid_at' => null])->save();

            $this->propertyRecordsFor($payable)->update(['paid_at' => null]);
        });
    }

    private function propertyRecordsFor(Model $payable): Builder
    {
        $recordIds = method_exists($payable, 'assessments')
            ? $payable->assessments()->pluck('record_id')
            : collect();

        return PropertyRecord::whereIn('id', $recordIds);
    }
}
