<?php

namespace App\Office\Services\Financiero\PropertyTax;

use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Support\Money\MoneyFactory;
use InvalidArgumentException;
use Money\Money;

/**
 * The amounts of a property tax document per fiscal year, in whole pesos and
 * named after AMS's assessment detail types: `property`, `fire_department`,
 * `environmental` (each with its gross `_interest` and its
 * `_interest_discount`), `gross_property`, `incentive_discount`,
 * `street_lighting`, `administrative_charge` and `total`.
 *
 * Assessments are calculated in cents and a document is charged in whole
 * pesos. This is the only place that goes from one to the other. A document
 * keeps the rows it was issued with (`HasYearAmounts`), and everything that
 * prints, charges, books or sends the document reads those, so all of them
 * add up to the same total.
 *
 * @phpstan-type YearRow array<string, int|string|null>
 */
class YearAmounts
{
    /** Assessment detail types, which name the year amounts. */
    public const DETAIL_TYPES = ['property', 'fire_department', 'environmental', 'street_lighting'];

    /**
     * What makes up a year's total, in the order rounding ties are settled,
     * and what a cash receipt allocates its money to. Interest is net of its
     * discount, since that is what is collected.
     */
    public const ALLOCATABLE = [
        'property', 'property_interest',
        'fire_department', 'fire_department_interest',
        'environmental', 'environmental_interest',
        'street_lighting', 'administrative_charge',
    ];

    /** The detail types whose interest a row keeps beside them. */
    private const WITH_INTEREST = ['property', 'fire_department', 'environmental'];

    private const CENTS = 100;

    /**
     * The years, oldest first, in whole pesos that add up to the exact sum
     * rounded up, or to `$total` when it is given.
     *
     * Every component is rounded down, and the pesos missing from the total go
     * to the components with the largest cents, one each; ties go to the older
     * year first. So a zero line never receives a peso, and each net component
     * ends less than a peso away from its exact value. The result depends on
     * nothing but the assessments, so it is the same every time.
     *
     * @param  iterable<Assessment>  $assessments  with `details` and `record` loaded or loadable
     * @param  Money|null  $administrativeCharge  added to the latest year
     * @return list<YearRow>
     *
     * @throws PropertyTaxCalculationException when an assessment cannot be told in whole pesos, or `$total` is out of reach by moving each component a peso at most
     */
    public function allocate(iterable $assessments, ?Money $administrativeCharge = null, ?Money $total = null): array
    {
        $assessments = $this->oldestFirst($assessments);

        if ($assessments === []) {
            return [];
        }

        $exact = array_map($this->bookableComponents(...), $assessments);
        $exact[array_key_last($exact)]['administrative_charge'] = $this->cents($administrativeCharge);

        $pesos = $this->split($exact, $total === null ? null : $this->pesosRoundedUp($this->cents($total)));

        return array_map($this->row(...), $assessments, $pesos);
    }

    /**
     * The years as a page that lets staff choose among them shows them: the
     * chosen ones as one document would charge them, and each other on its own.
     *
     * @param  iterable<Assessment>  $assessments
     * @param  array<int>  $years  the chosen ones
     * @return list<YearRow>
     *
     * @throws PropertyTaxCalculationException
     */
    public function allocateChosen(iterable $assessments, array $years, ?Money $administrativeCharge = null): array
    {
        [$chosen, $others] = collect($assessments)->partition(fn (Assessment $assessment): bool => in_array((int) $assessment->fiscal_year, $years, true));

        return collect($this->allocate($chosen, $administrativeCharge))
            ->concat($others->flatMap(fn (Assessment $assessment): array => $this->allocate([$assessment])))
            ->sortBy('fiscal_year')
            ->values()
            ->all();
    }

    /**
     * The years with every detail rounded up on its own: how vouchers sent
     * before documents kept their amounts told what a year cost, so what the
     * payments of an older agreement settled can still be told.
     *
     * @param  iterable<Assessment>  $assessments
     * @return list<YearRow>
     *
     * @throws PropertyTaxCalculationException
     */
    public function allocatePerDetail(iterable $assessments): array
    {
        return array_map(function (Assessment $assessment): array {
            $components = $this->bookableComponents($assessment);
            $pesos = [];

            foreach (self::DETAIL_TYPES as $type) {
                $pesos += $this->split([array_intersect_key($components, [$type => true, "{$type}_interest" => true])])[0];
            }

            return $this->row($assessment, [...$pesos, 'administrative_charge' => 0]);
        }, $this->oldestFirst($assessments));
    }

    /**
     * The years with every figure rounded up on its own, which need not add
     * up: how documents were printed before they kept their amounts. Only to
     * show one whose assessments cannot be told in whole pesos.
     *
     * @param  iterable<Assessment>  $assessments
     * @return list<YearRow>
     */
    public function roundedAlone(iterable $assessments, ?Money $administrativeCharge = null): array
    {
        $assessments = $this->oldestFirst($assessments);
        $latest = array_key_last($assessments);

        return array_map(function (Assessment $assessment, int $index) use ($administrativeCharge, $latest): array {
            $pesos = array_map($this->pesosRoundedUp(...), $this->components($assessment));
            $pesos['administrative_charge'] = $index === $latest ? $this->pesosRoundedUp($this->cents($administrativeCharge)) : 0;

            return [
                ...$this->row($assessment, $pesos),
                'total' => (string) ($this->pesosRoundedUp($this->cents($assessment->total)) + $pesos['administrative_charge']),
            ];
        }, $assessments, array_keys($assessments));
    }

    /**
     * The sum of the rows' totals.
     *
     * @param  list<YearRow>  $rows
     */
    public static function total(array $rows): Money
    {
        return MoneyFactory::fromDecimalString((string) array_sum(array_map(intval(...), array_column($rows, 'total'))));
    }

    /**
     * What a new document made from another one's rows charges: the same pesos
     * for the given years, with its own charge, in whole pesos, in place of
     * the other document's.
     *
     * @param  list<YearRow>  $rows
     * @param  array<int>  $years
     * @return list<YearRow>
     */
    public static function copy(array $rows, array $years, ?Money $administrativeCharge = null): array
    {
        $rows = array_values(array_filter($rows, fn (array $row): bool => in_array((int) $row['fiscal_year'], array_map(intval(...), $years), true)));
        $charge = (int) MoneyFactory::toWholeUnitDecimalString($administrativeCharge ?? MoneyFactory::zero());
        $latest = array_key_last($rows);

        foreach ($rows as $index => $row) {
            $own = $index === $latest ? $charge : 0;

            $rows[$index]['total'] = (string) ((int) $row['total'] - (int) $row['administrative_charge'] + $own);
            $rows[$index]['administrative_charge'] = (string) $own;
        }

        return $rows;
    }

    /**
     * The rows as vouchers carry them, one detail per type. The administrative
     * charge is not one of them: it belongs to the document. The property
     * detail is always there, so a year is never without details.
     *
     * @param  list<YearRow>  $rows
     * @return list<array{fiscal_year: int, details: list<array<string, string>>}>
     */
    public static function assessments(array $rows): array
    {
        return array_map(function (array $row): array {
            $details = [];

            foreach (self::DETAIL_TYPES as $type) {
                $net = (int) $row[$type];
                $interest = (int) ($row["{$type}_interest"] ?? 0);
                $interestDiscount = (int) ($row["{$type}_interest_discount"] ?? 0);

                if ($type !== 'property' && $net === 0 && $interest === 0) {
                    continue;
                }

                $details[] = [
                    'type' => $type,
                    'gross_value' => $type === 'property' ? (string) $row['gross_property'] : (string) $net,
                    'net_value' => (string) $net,
                    'incentive_discount' => $type === 'property' ? (string) $row['incentive_discount'] : '0',
                    'interest' => (string) $interest,
                    'interest_discount' => (string) $interestDiscount,
                    'total' => (string) ($net + $interest - $interestDiscount),
                ];
            }

            return ['fiscal_year' => (int) $row['fiscal_year'], 'details' => $details];
        }, $rows);
    }

    /**
     * The rows as the bridge's year lists name them.
     *
     * @param  list<YearRow>  $rows
     * @return list<YearRow>
     */
    public static function forBridge(array $rows): array
    {
        return array_map(fn (array $row): array => array_diff_key($row, ['gross_property' => true]), $rows);
    }

    /**
     * Each component of the row as `ALLOCATABLE` names it, interest net of its
     * discount.
     *
     * @param  YearRow  $row
     * @return array<string, int>
     */
    public static function componentsOf(array $row): array
    {
        $components = [];

        foreach (self::ALLOCATABLE as $component) {
            $components[$component] = (int) $row[$component] - (int) ($row["{$component}_discount"] ?? 0);
        }

        return $components;
    }

    /**
     * @param  iterable<Assessment>  $assessments
     * @return list<Assessment>
     */
    private function oldestFirst(iterable $assessments): array
    {
        return collect($assessments)->sortBy('fiscal_year')->values()->all();
    }

    /**
     * @return array<string, int>
     *
     * @throws PropertyTaxCalculationException when one is negative, or it does not say what its total is made of
     */
    private function bookableComponents(Assessment $assessment): array
    {
        $components = $this->components($assessment);

        if (min($components) < 0) {
            throw new PropertyTaxCalculationException('exceptions.office.treasury.property_tax.negative_amount', ['year' => $assessment->fiscal_year]);
        }

        if ($assessment->details->isEmpty() && $this->cents($assessment->total) !== 0) {
            throw new PropertyTaxCalculationException('exceptions.office.treasury.property_tax.missing_breakdown', ['year' => $assessment->fiscal_year]);
        }

        return $components;
    }

    /**
     * An assessment's exact components, in cents.
     *
     * @return array<string, int>
     */
    private function components(Assessment $assessment): array
    {
        $components = array_fill_keys(self::ALLOCATABLE, 0);

        foreach ($assessment->details as $detail) {
            if (! in_array($detail->type, self::DETAIL_TYPES, true)) {
                throw new InvalidArgumentException("Unknown assessment detail type [{$detail->type}].");
            }

            $interest = $this->cents($detail->interest) - $this->cents($detail->interest_discount);

            // A row has no interest of its own for the other types: theirs stays in the value, so no money is lost.
            $components[in_array($detail->type, self::WITH_INTEREST, true) ? "{$detail->type}_interest" : $detail->type] += $interest;
            $components[$detail->type] += $this->cents($detail->net_amount);
        }

        return $components;
    }

    /**
     * @param  list<array<string, int>>  $exact  components per year, in cents
     * @param  int|null  $total  in pesos; the exact sum rounded up when null
     * @return list<array<string, int>> the same components, in pesos
     *
     * @throws PropertyTaxCalculationException
     */
    private function split(array $exact, ?int $total = null): array
    {
        $pesos = [];
        $positive = [];
        $sum = 0;

        foreach ($exact as $year => $components) {
            foreach ($components as $component => $cents) {
                $sum += $cents;
                $pesos[$year][$component] = intdiv($cents, self::CENTS);

                if ($cents > 0) {
                    $positive[] = ['year' => $year, 'component' => $component, 'cents' => $cents % self::CENTS];
                }
            }
        }

        $total ??= $this->pesosRoundedUp($sum);
        $missing = $total - array_sum(array_map(array_sum(...), $pesos));

        // Sorting keeps the order of equals, which is the one ties are settled in.
        usort($positive, fn (array $a, array $b): int => $b['cents'] <=> $a['cents']);

        // Only a given total can be below the pesos already there: whole components are the ones that can lose one.
        $candidates = $missing >= 0 ? $positive : array_values(array_filter($positive, fn (array $candidate): bool => $candidate['cents'] === 0));

        if (abs($missing) > count($candidates)) {
            throw new PropertyTaxCalculationException('exceptions.office.treasury.property_tax.total_out_of_reach', ['total' => $total]);
        }

        foreach (array_slice($candidates, 0, abs($missing)) as $candidate) {
            $pesos[$candidate['year']][$candidate['component']] += $missing <=> 0;
        }

        return $pesos;
    }

    /**
     * @param  array<string, int>  $pesos  as `split()` returns them
     * @return YearRow
     */
    private function row(Assessment $assessment, array $pesos): array
    {
        $appraisal = $assessment->record?->appraisal_value;
        $incentiveDiscount = $this->wholeDiscount($assessment, 'property', 'incentive_discount');

        $row = [
            'fiscal_year' => (int) $assessment->fiscal_year,
            'appraisal' => $appraisal === null ? null : MoneyFactory::toWholeUnitDecimalString($appraisal),
            'rate_per_mille' => (string) (float) ($assessment->record->rate_per_mille ?? 0),
            'gross_property' => (string) ($pesos['property'] + $incentiveDiscount),
        ];

        foreach (self::WITH_INTEREST as $type) {
            $interestDiscount = $this->wholeDiscount($assessment, $type, 'interest_discount');

            $row[$type] = (string) $pesos[$type];
            $row["{$type}_interest"] = (string) ($pesos["{$type}_interest"] + $interestDiscount);
            $row["{$type}_interest_discount"] = (string) $interestDiscount;

            if ($type === 'property') {
                $row['incentive_discount'] = (string) $incentiveDiscount;
            }
        }

        return [
            ...$row,
            'street_lighting' => (string) $pesos['street_lighting'],
            'administrative_charge' => (string) $pesos['administrative_charge'],
            'total' => (string) array_sum($pesos),
        ];
    }

    /**
     * A discount in whole pesos, rounded down.
     */
    private function wholeDiscount(Assessment $assessment, string $type, string $discount): int
    {
        return intdiv(
            $assessment->details->where('type', $type)->sum(fn (AssessmentDetail $detail): int => $this->cents($detail->{$discount})),
            self::CENTS,
        );
    }

    private function pesosRoundedUp(int $cents): int
    {
        return (int) ceil($cents / self::CENTS);
    }

    private function cents(?Money $money): int
    {
        return (int) ($money?->getAmount() ?? 0);
    }
}
