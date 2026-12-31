<?php

namespace App\Office\Services\Treasury;

use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Resolves outstanding PropertyTax invoices, regular or authorized (they
 * share the consecutive series and both print a barcode), from the
 * Reference1 (owner identification number) / Reference2 (invoice
 * consecutive) pair eCollect's ERP Agent methods use to identify a document.
 * The manual is explicit that the same ReferenceArray returned by
 * `GetRecordsForPayment` is echoed back in `NotifyPayments`, so both the
 * query and notification endpoints resolve a document the same way.
 */
class EcollectAgentInvoiceLookupService
{
    /**
     * @return Collection<int, Invoice|AuthorizedInvoice>
     */
    public function resolve(?string $reference1, ?string $reference2): Collection
    {
        if (! $reference2 && ! $reference1) {
            return new Collection;
        }

        return collect([Invoice::class, AuthorizedInvoice::class])
            ->reduce(fn (Collection $found, string $model) => $found->concat(
                $model::query()
                    ->notAnnulled()
                    ->whereNull('paid_at')
                    ->when(
                        $reference2,
                        fn (Builder $query) => $query->where('consecutive', $reference2),
                        fn (Builder $query) => $query->whereHas('property.owners', fn (Builder $owners) => $owners->where('identification_number', $reference1)),
                    )
                    ->get(),
            ), new Collection);
    }
}
