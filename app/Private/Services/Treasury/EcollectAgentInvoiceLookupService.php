<?php

namespace App\Private\Services\Treasury;

use App\Private\Models\Treasury\PropertyTax\Invoice;
use Illuminate\Database\Eloquent\Collection;

/**
 * Resolves outstanding PropertyTax invoices from the Reference1 (owner
 * identification number) / Reference2 (invoice consecutive) pair eCollect's
 * ERP Agent methods use to identify a document. The manual is explicit that
 * the same ReferenceArray returned by `GetRecordsForPayment` is echoed back
 * in `NotifyPayments`, so both the query and notification endpoints resolve
 * a document the same way.
 */
class EcollectAgentInvoiceLookupService
{
    /**
     * @return Collection<int, Invoice>
     */
    public function resolve(?string $reference1, ?string $reference2): Collection
    {
        if ($reference2) {
            return Invoice::where('consecutive', $reference2)->whereNull('paid_at')->get();
        }

        if ($reference1) {
            return Invoice::whereNull('paid_at')
                ->whereHas('property.owners', fn ($query) => $query->where('identification_number', $reference1))
                ->get();
        }

        return new Collection;
    }
}
