<?php

namespace App\Private\Services\Treasury;

use App\Private\Models\Treasury\IcaPayment;
use App\Private\Services\Financiero\Treasury\FinancieroIcaLiquidation;
use Illuminate\Support\Collection;

/**
 * Resolves the Industry and Commerce Tax (ICA) installments a taxpayer can
 * still pay, for eCollect's ERP Agent methods. The counterpart of
 * `EcollectAgentInvoiceLookupService` for the ICA service code: the
 * liquidations live in Financiero, so each match is an unsaved `IcaPayment`
 * built from what Financiero reports. Reference1 is the taxpayer's
 * identification number, Reference2 the Financiero liquidation number and
 * Reference3 the installment, echoed back by `NotifyPayments` like the rest
 * of the ReferenceArray.
 */
class EcollectAgentIcaLookupService
{
    public function __construct(protected FinancieroIcaLiquidation $liquidations) {}

    /**
     * @return Collection<int, IcaPayment>
     */
    public function resolve(?string $reference1, ?string $reference2, ?string $reference3 = null): Collection
    {
        if (filled($reference2) && ! ctype_digit($reference2)) {
            return new Collection;
        }

        $matches = collect($this->liquidations->pending($reference1, filled($reference2) ? (int) $reference2 : null))
            ->when(filled($reference3), fn (Collection $liquidations) => $liquidations->where('installment', (int) $reference3))
            ->map(fn (array $liquidation) => $this->toPayable($liquidation));

        return new Collection($matches->values()->all());
    }

    /**
     * @param  array<string, mixed>  $liquidation
     */
    private function toPayable(array $liquidation): IcaPayment
    {
        return new IcaPayment([
            'financiero_liquidation_id' => $liquidation['id_industria'],
            'taxpayer_identification' => $liquidation['tercero'],
            'fiscal_year' => $liquidation['fiscal_year'],
            'installment' => $liquidation['installment'],
            'installments' => $liquidation['installments'],
            'amount' => (string) $liquidation['amount'],
            'snapshot' => $liquidation,
        ]);
    }
}
