<?php

namespace App\Private\Services\Financiero\Treasury;

use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Services\Financiero\FinancieroApiClient;
use App\Private\Support\Money\MoneyFactory;
use InvalidArgumentException;
use Money\Money;

/**
 * Mirrors an invoice into Financiero's legacy `tesoliquidapredial*` tables.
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

    /** Assessment detail types, which name the year amounts sent to Financiero. */
    private const DETAIL_TYPES = ['property', 'fire_department', 'environmental', 'street_lighting'];

    /**
     * Writes (or rewrites, while still open) the mirror of an invoice.
     */
    public function upsert(Invoice $invoice): void
    {
        app(FinancieroApiClient::class)->post('/property-tax-liquidations', $this->buildPayload($invoice));
    }

    /**
     * @param  self::STATE_*  $state
     */
    public function setState(Invoice $invoice, string $state): void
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
    public function stateFor(Invoice $invoice): string
    {
        if ($invoice->trashed()) {
            return self::STATE_ANNULLED;
        }

        return $invoice->paid_at !== null ? self::STATE_PAID : self::STATE_OPEN;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPayload(Invoice $invoice): array
    {
        $property = $invoice->property;
        $assessments = $invoice->assessments->sortBy('fiscal_year')->values();
        $mainOwner = $property->owners()->mainAsOf(max($invoice->years))->first();

        $years = $assessments->map(fn (Assessment $assessment) => $this->yearAmounts($assessment))->all();

        // v0.1 folded the statute's recibo_caja fee into every year's total_liquidacion and stored it
        // in every year's `_desc.cobro_papeleria`, so a multi-year receipt charged it once per year.
        // AMS charges it once per invoice: it rides on the latest year only, inside that year's total.
        $lastIndex = array_key_last($years);

        if ($lastIndex !== null && $invoice->administrative_charge !== null) {
            $years[$lastIndex]['administrative_charge'] = $invoice->administrative_charge;
            $years[$lastIndex]['total'] = $years[$lastIndex]['total']->add($invoice->administrative_charge);
        }

        // Amounts go out rounded up to whole pesos, like eCollect's TransValue. Rounding each year's
        // total on its own can drift a peso from the rounded invoice total, which Financiero rejects,
        // so the latest year absorbs the difference.
        if ($lastIndex !== null) {
            $invoiceTotal = MoneyFactory::ceilToMajorUnit($invoice->amount);
            $roundedYears = array_map(fn (array $year) => MoneyFactory::ceilToMajorUnit($year['total']), $years);
            $drift = $invoiceTotal->subtract(array_reduce($roundedYears, fn (Money $sum, Money $total) => $sum->add($total), MoneyFactory::zero()));
            $years[$lastIndex]['total'] = $roundedYears[$lastIndex]->add($drift);
            foreach (array_keys($years) as $index) {
                $years[$index]['total'] = $index === $lastIndex ? $years[$index]['total'] : $roundedYears[$index];
            }
        }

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
            'years' => array_map(fn (array $year) => array_map(
                fn (mixed $value) => $value instanceof Money ? MoneyFactory::toWholeUnitDecimalString($value) : $value,
                $year,
            ), $years),
        ];
    }

    /**
     * Collapses an assessment's details into year amounts named by detail
     * type, which Financiero writes into a `tesoliquidapredial_det` / `_desc`
     * row. Interest stays gross here, with its discount beside it, the way
     * Financiero's cash desk subtracts it.
     *
     * @return array<string, int|float|Money>
     */
    private function yearAmounts(Assessment $assessment): array
    {
        $zero = MoneyFactory::zero();
        $year = [
            'fiscal_year' => (int) $assessment->fiscal_year,
            'appraisal' => $assessment->record->appraisal_value,
            'rate_per_mille' => (float) ($assessment->record->rate_per_mille ?? 0),
            'property' => $zero, 'property_interest' => $zero,
            'property_interest_discount' => $zero, 'incentive_discount' => $zero,
            'fire_department' => $zero, 'fire_department_interest' => $zero, 'fire_department_interest_discount' => $zero,
            'environmental' => $zero, 'environmental_interest' => $zero, 'environmental_interest_discount' => $zero,
            'street_lighting' => $zero,
            'administrative_charge' => $zero,
            'total' => $zero,
        ];

        foreach ($assessment->details as $detail) {
            $prefix = in_array($detail->type, self::DETAIL_TYPES, true)
                ? $detail->type
                : throw new InvalidArgumentException("Unknown assessment detail type [{$detail->type}].");

            $year['total'] = $year['total']->add($detail->total);
            $year[$prefix] = $year[$prefix]->add($detail->net_value ?? $zero);

            if ($prefix === 'street_lighting') {
                continue;
            }

            $year["{$prefix}_interest"] = $year["{$prefix}_interest"]->add($detail->interest ?? $zero);
            $year["{$prefix}_interest_discount"] = $year["{$prefix}_interest_discount"]->add($detail->interest_discount ?? $zero);

            if ($prefix === 'property') {
                $year['incentive_discount'] = $year['incentive_discount']->add($detail->incentive_discount ?? $zero);
            }
        }

        return $year;
    }
}
