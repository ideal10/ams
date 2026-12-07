<?php

namespace App\Private\Services\Financiero\Treasury;

use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Services\Financiero\FinancieroApiClient;
use App\Private\Services\Financiero\PropertyTax\YearAmounts;
use App\Private\Support\Money\MoneyFactory;

/**
 * Mirrors an invoice, regular or authorized (they share the consecutive
 * series), into Financiero's legacy `tesoliquidapredial*` tables.
 *
 * TRANSITIONAL: AMS is the system of record for invoices. The mirror exists
 * only because Financiero's cash desk (`teso-recibocaja.php`), its recibo de
 * caja reflejar pages and `ReconocimientoLiquidacionModel` still read those
 * tables, keyed by the invoice's `consecutive` (Financiero's `idpredial` is
 * defined to match it). Once those readers fetch the invoice from AMS, delete
 * this class, its job and the two `api/property-tax-liquidation*.php`
 * endpoints. See `docs/gaps.md`, "Retire the tesoliquidapredial mirror".
 *
 * Replaces v0.1's `OldLiquidacion`. Failures throw so the caller
 * (`SyncPropertyTaxLiquidation`) can retry.
 */
class FinancieroPropertyTaxLiquidation
{
    public const STATE_OPEN = 'S';

    public const STATE_PAID = 'P';

    public const STATE_ANNULLED = 'N';

    /**
     * Writes (or rewrites, while still open) the mirror of an invoice.
     */
    public function upsert(Invoice|AuthorizedInvoice $invoice): void
    {
        app(FinancieroApiClient::class)->post('/property-tax-liquidations', $this->buildPayload($invoice));
    }

    /**
     * @param  self::STATE_*  $state
     */
    public function setState(Invoice|AuthorizedInvoice $invoice, string $state): void
    {
        $this->setStateByConsecutive($invoice->consecutive, $state);
    }

    /**
     * @param  self::STATE_*  $state
     */
    public function setStateByConsecutive(int $consecutive, string $state): void
    {
        app(FinancieroApiClient::class)->post('/property-tax-liquidation-state', [
            'consecutive' => $consecutive,
            'state' => $state,
        ]);
    }

    /**
     * The state the mirror should be in for the invoice as it is now.
     *
     * @return self::STATE_*
     */
    public function stateFor(Invoice|AuthorizedInvoice $invoice): string
    {
        if ($invoice->trashed()) {
            return self::STATE_ANNULLED;
        }

        return $invoice->paid_at !== null ? self::STATE_PAID : self::STATE_OPEN;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPayload(Invoice|AuthorizedInvoice $invoice): array
    {
        $property = $invoice->property;
        $assessments = $invoice->assessments->sortBy('fiscal_year')->values();
        $mainOwner = $property->owners()->mainAsOf(max($invoice->years))->first();

        $years = app(YearAmounts::class)->forDocument($invoice);

        return [
            'consecutive' => $invoice->consecutive,
            'cadastral_code' => $property->cadastral_code,
            'payer_identification' => $mainOwner?->identification_number,
            'owner_order' => $mainOwner?->order,
            'owner_total' => $mainOwner === null
                ? 0
                : $property->owners()->where('fiscal_year', $mainOwner->fiscal_year)->count(),
            'issued_at' => ($invoice->created_at ?? now())->toDateString(),
            'concept' => 'Años Liquidados: '.implode(' ', $assessments->pluck('fiscal_year')->all()),
            'property_tax_rate' => (float) ($assessments->last()?->record->rate_per_mille ?? 0),
            'total' => MoneyFactory::toWholeUnitDecimalString($invoice->amount),
            'user' => 'AMS',
            'years' => array_map(fn (array $year) => YearAmounts::toWholeUnits($year), $years),
        ];
    }
}
