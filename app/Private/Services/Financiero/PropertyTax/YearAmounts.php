<?php

namespace App\Private\Services\Financiero\PropertyTax;

use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Support\Money\MoneyFactory;
use InvalidArgumentException;
use Money\Money;

/**
 * The per-fiscal-year amounts Financiero books and prints for a property tax
 * document, named after AMS's assessment detail types: `property`,
 * `fire_department`, `environmental` (each with its gross `_interest` and its
 * `_interest_discount`), `incentive_discount`, `street_lighting`,
 * `administrative_charge` and `total`.
 *
 * Shared by the invoice mirror (FinancieroPropertyTaxLiquidation) and the
 * read routes Financiero calls, so both give the same numbers.
 */
class YearAmounts
{
    /** Assessment detail types, which name the year amounts. */
    public const DETAIL_TYPES = ['property', 'fire_department', 'environmental', 'street_lighting'];

    /**
     * What a cash receipt allocates its money to, per fiscal year. Interest is
     * allocated net of its discount, since that is what was collected.
     */
    public const ALLOCATABLE = [
        'property', 'property_interest',
        'fire_department', 'fire_department_interest',
        'environmental', 'environmental_interest',
        'street_lighting', 'administrative_charge',
    ];

    /**
     * One assessment's amounts. Interest stays gross, with its discount
     * beside it, the way Financiero's cash desk subtracts it.
     *
     * @return array<string, int|float|Money|null>
     */
    public function forAssessment(Assessment $assessment): array
    {
        $zero = MoneyFactory::zero();
        $year = [
            'fiscal_year' => (int) $assessment->fiscal_year,
            'appraisal' => $assessment->record?->appraisal_value,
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
            $type = in_array($detail->type, self::DETAIL_TYPES, true)
                ? $detail->type
                : throw new InvalidArgumentException("Unknown assessment detail type [{$detail->type}].");

            $year['total'] = $year['total']->add($detail->total);
            $year[$type] = $year[$type]->add($detail->net_value ?? $zero);

            if ($type === 'street_lighting') {
                continue;
            }

            $year["{$type}_interest"] = $year["{$type}_interest"]->add($detail->interest ?? $zero);
            $year["{$type}_interest_discount"] = $year["{$type}_interest_discount"]->add($detail->interest_discount ?? $zero);

            if ($type === 'property') {
                $year['incentive_discount'] = $year['incentive_discount']->add($detail->incentive_discount ?? $zero);
            }
        }

        return $year;
    }

    /**
     * A document's years, oldest first, as Financiero books them: the
     * administrative charge rides on the latest year, inside its total, and
     * every total is rounded up to whole pesos with the latest year absorbing
     * the drift, so the years add up to the rounded document amount.
     *
     * @return list<array<string, int|float|Money|null>>
     */
    public function forDocument(Invoice|AuthorizedInvoice $document): array
    {
        $years = $document->assessments->sortBy('fiscal_year')->values()
            ->map(fn (Assessment $assessment) => $this->forAssessment($assessment))
            ->all();

        $lastIndex = array_key_last($years);

        if ($lastIndex === null) {
            return [];
        }

        if ($document->administrative_charge !== null) {
            $years[$lastIndex]['administrative_charge'] = $document->administrative_charge;
            $years[$lastIndex]['total'] = $years[$lastIndex]['total']->add($document->administrative_charge);
        }

        $documentTotal = MoneyFactory::ceilToMajorUnit($document->amount);
        $roundedTotals = array_map(fn (array $year) => MoneyFactory::ceilToMajorUnit($year['total']), $years);
        $drift = $documentTotal->subtract(array_reduce($roundedTotals, fn (Money $sum, Money $total) => $sum->add($total), MoneyFactory::zero()));

        foreach (array_keys($years) as $index) {
            $years[$index]['total'] = $index === $lastIndex ? $roundedTotals[$index]->add($drift) : $roundedTotals[$index];
        }

        return $years;
    }

    /**
     * The year amounts with every money value as a whole-peso string, the
     * components adding up to the whole-peso `total`.
     *
     * Ceiling every component on its own can add a peso or two over the
     * ceiled total, and Financiero books the components while checking the
     * total. Interest absorbs the difference, or the first net amount when the
     * year has no interest.
     *
     * @param  array<string, int|float|Money|null>  $year
     * @return array<string, int|float|string|null>
     */
    public static function toWholeUnits(array $year): array
    {
        $whole = array_map(
            fn (mixed $value) => $value instanceof Money ? MoneyFactory::toWholeUnitDecimalString($value) : $value,
            $year,
        );

        if (! ($year['total'] ?? null) instanceof Money) {
            return $whole;
        }

        $nets = array_values(array_filter(['property', 'fire_department', 'environmental', 'street_lighting'], fn (string $key) => isset($whole[$key])));
        $interests = array_values(array_filter(['property', 'fire_department', 'environmental'], fn (string $key) => isset($whole["{$key}_interest"])));

        $booked = (int) ($whole['administrative_charge'] ?? 0);

        foreach ($nets as $key) {
            $booked += (int) $whole[$key];
        }

        foreach ($interests as $key) {
            $booked += (int) $whole["{$key}_interest"] - (int) ($whole["{$key}_interest_discount"] ?? 0);
        }

        $drift = (int) $whole['total'] - $booked;

        if ($drift === 0) {
            return $whole;
        }

        foreach (array_reverse($interests) as $key) {
            $interest = (int) $whole["{$key}_interest"];

            if ($interest > 0 && $interest + $drift >= (int) ($whole["{$key}_interest_discount"] ?? 0)) {
                $whole["{$key}_interest"] = (string) ($interest + $drift);

                return $whole;
            }
        }

        foreach ($nets as $key) {
            if ((int) $whole[$key] + $drift >= 0) {
                $whole[$key] = (string) ((int) $whole[$key] + $drift);

                return $whole;
            }
        }

        return $whole;
    }
}
