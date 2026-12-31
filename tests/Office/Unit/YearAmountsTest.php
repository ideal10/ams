<?php

namespace Tests\Office\Unit;

use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Helpers\Treasury\AssessmentLiquidationTable;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Services\Financiero\Treasury\VoucherAmounts;
use App\Office\Support\Money\MoneyFactory;
use Money\Money;
use Tests\Office\Feature\Concerns\GeneratesAssessments;
use Tests\TestCase;

class YearAmountsTest extends TestCase
{
    use GeneratesAssessments;

    private const DOCUMENTS = 3000;

    public function test_year_components_add_up_to_the_whole_total(): void
    {
        // 100.20 + 5.30 = 105.50 is 106 pesos; each one rounded up alone would be 107.
        [$row] = $this->allocate([$this->year(2024, ['property' => ['net_value' => '100.20', 'interest' => '5.30']])]);

        $this->assertSame(['100', '6', '106'], [$row['property'], $row['property_interest'], $row['total']]);
    }

    public function test_an_interest_discount_is_rounded_down_and_the_gross_interest_covers_it(): void
    {
        [$row] = $this->allocate([$this->year(2024, ['property' => ['net_value' => '80.20', 'interest' => '10.20', 'interest_discount' => '2.90']])]);

        // Net interest 7.30 has the larger cents, so it gets the missing peso.
        $this->assertSame(['80', '10', '2', '88'], [$row['property'], $row['property_interest'], $row['property_interest_discount'], $row['total']]);
    }

    public function test_the_missing_pesos_go_to_the_largest_cents(): void
    {
        [$row] = $this->allocate([$this->year(2024, ['property' => ['net_value' => '0'], 'fire_department' => ['net_value' => '10.30'], 'environmental' => ['net_value' => '20.60']])]);

        $this->assertSame(['0', '10', '21', '31'], [$row['property'], $row['fire_department'], $row['environmental'], $row['total']]);
    }

    public function test_ties_go_to_the_older_year_and_then_to_the_first_concept(): void
    {
        $year = fn (int $year) => $this->year($year, ['property' => ['net_value' => '10.25'], 'fire_department' => ['net_value' => '10.25']]);

        $rows = $this->allocate([$year(2025), $year(2024)]);

        $this->assertSame([2024, 2025], array_column($rows, 'fiscal_year'));
        $this->assertSame(['11', '10'], array_column($rows, 'property'));
        $this->assertSame(['10', '10'], array_column($rows, 'fire_department'));
    }

    public function test_the_administrative_charge_goes_on_the_latest_year(): void
    {
        $rows = $this->allocate([
            $this->year(2024, ['property' => ['net_value' => '100.20']]),
            $this->year(2025, ['property' => ['net_value' => '50']]),
        ], '3');

        $this->assertSame(['0', '3'], array_column($rows, 'administrative_charge'));
        $this->assertSame(['101', '53'], array_column($rows, 'total'));
    }

    public function test_a_given_total_is_reached_moving_each_component_one_peso_at_most(): void
    {
        $assessments = [$this->year(2024, ['property' => ['net_value' => '100.20', 'interest' => '5']])];
        $total = fn (string $total): array => (new YearAmounts)->allocate($assessments, null, MoneyFactory::fromDecimalString($total));

        $this->assertSame(['101', '6'], [$total('107')[0]['property'], $total('107')[0]['property_interest']]);
        $this->assertSame(['100', '4'], [$total('104')[0]['property'], $total('104')[0]['property_interest']]);

        foreach (['108', '103'] as $outOfReach) {
            try {
                $total($outOfReach);
                $this->fail("{$outOfReach} is more than a peso per component away.");
            } catch (PropertyTaxCalculationException $exception) {
                $this->assertSame('exceptions.office.treasury.property_tax.total_out_of_reach', $exception->translationKey());
            }
        }
    }

    public function test_street_lighting_interest_is_not_lost(): void
    {
        [$row] = $this->allocate([$this->year(2024, ['street_lighting' => ['net_value' => '10', 'interest' => '2.50']])]);

        $this->assertSame(['13', '13'], [$row['street_lighting'], $row['total']]);
    }

    public function test_what_cannot_be_booked_is_refused_and_still_printed(): void
    {
        $negative = $this->year(2024, ['property' => ['net_value' => '100', 'interest' => '1', 'interest_discount' => '5.50']]);
        $withoutDetails = $this->year(2023, [])->forceFill(['total' => '500']);

        foreach (['negative_amount' => $negative, 'missing_breakdown' => $withoutDetails] as $error => $assessment) {
            try {
                $this->allocate([$assessment]);
                $this->fail("It should be refused with {$error}.");
            } catch (PropertyTaxCalculationException $exception) {
                $this->assertSame("exceptions.office.treasury.property_tax.{$error}", $exception->translationKey());
            }
        }

        $printed = (new YearAmounts)->roundedAlone([$negative, $withoutDetails], MoneyFactory::fromDecimalString('2.10'));

        $this->assertSame(['500', '99'], array_column($printed, 'total'));
        $this->assertSame('3', $printed[1]['administrative_charge']);
    }

    public function test_generated_documents_and_those_made_from_their_years_add_up_next_to_their_exact_amounts(): void
    {
        for ($document = 1; $document <= self::DOCUMENTS; $document++) {
            $context = "Seed {$this->generatorSeed()}, document {$document}.";
            $years = $this->randomYears();
            $assessments = $this->assessmentsOf($years);
            $charge = $this->randomCharge();
            $wholeCharge = $charge === null ? null : MoneyFactory::ceilToMajorUnit($charge);
            $rows = (new YearAmounts)->allocate($assessments, $wholeCharge);

            $exact = array_sum(array_map(fn (array $year): int => $this->centsOf($this->totalOf($year)), $years));
            $expected = MoneyFactory::ceilToMajorUnit(new Money($exact, MoneyFactory::zero()->getCurrency()))->add($wholeCharge ?? MoneyFactory::zero());
            $this->assertTrue($expected->equals(YearAmounts::total($rows)), $context);

            foreach ($rows as $index => $row) {
                $this->assertNextToExact($row, $years[$index], $context);
            }

            $this->assertVoucherAccepts($rows, $context);
            $this->assertPrintedColumnsAddUp($rows, $context);

            $this->assertSomeYearsKeepTheirPesos($rows, $context);

            if ($document % 10 === 0) {
                $this->assertSame($rows, (new YearAmounts)->allocate($this->randomizer()->shuffleArray($assessments), $wholeCharge), $context);
                $this->assertVoucherAccepts((new YearAmounts)->allocatePerDetail($assessments), $context);
            }
        }
    }

    /**
     * What an authorized invoice or an agreement made from some years of a
     * statement charges.
     *
     * @param  list<array<string, int|string|null>>  $statement
     */
    private function assertSomeYearsKeepTheirPesos(array $statement, string $context): void
    {
        $byYear = array_column($statement, null, 'fiscal_year');
        $years = $this->randomizer()->pickArrayKeys($byYear, $this->randomizer()->getInt(1, count($byYear)));
        $charge = $this->randomizer()->getInt(0, 5000);
        $withoutCharge = fn (array $row): array => [...$row, 'administrative_charge' => '0', 'total' => (string) ($row['total'] - $row['administrative_charge'])];

        $copy = YearAmounts::copy($statement, $years, MoneyFactory::fromDecimalString((string) $charge));

        $expected = array_map($withoutCharge, array_values(array_intersect_key($byYear, array_flip($years))));
        $this->assertSame($expected, array_map($withoutCharge, $copy), $context);
        $this->assertSame((string) (array_sum(array_column($expected, 'total')) + $charge), MoneyFactory::toWholeUnitDecimalString(YearAmounts::total($copy)), $context);
        $this->assertVoucherAccepts($copy, $context);
    }

    /**
     * @param  array<string, int|string|null>  $row
     * @param  array{fiscal_year: int, details: list<array<string, string>>}  $year
     */
    private function assertNextToExact(array $row, array $year, string $context): void
    {
        $details = array_column($year['details'], null, 'type');
        $components = YearAmounts::componentsOf($row);

        foreach (YearAmounts::DETAIL_TYPES as $type) {
            $detail = $details[$type] ?? [];
            $interest = $this->centsOf($detail['interest'] ?? null) - $this->centsOf($detail['interest_discount'] ?? null);
            $exact = [
                $type => $this->centsOf($detail['net_value'] ?? null),
                ...($type === 'street_lighting' ? [] : ["{$type}_interest" => $interest]),
            ];

            foreach ($exact as $component => $cents) {
                if ($components[$component] < 0 || abs($components[$component] * 100 - $cents) >= 100) {
                    $this->fail("{$context} {$component} of {$year['fiscal_year']} is {$components[$component]} pesos and was {$cents} cents.");
                }
            }
        }

        $this->assertSame((int) $row['gross_property'], (int) $row['property'] + (int) $row['incentive_discount'], $context);
        $this->assertLessThan(100, $this->centsOf($details['property']['incentive_discount']) - (int) $row['incentive_discount'] * 100, $context);
    }

    /**
     * @param  list<array<string, int|string|null>>  $rows
     */
    private function assertVoucherAccepts(array $rows, string $context): void
    {
        $charge = (string) array_sum(array_map(intval(...), array_column($rows, 'administrative_charge')));
        $assessments = YearAmounts::assessments($rows);

        VoucherAmounts::assertAddUp($assessments, ['total' => MoneyFactory::toWholeUnitDecimalString(YearAmounts::total($rows))], $charge);

        $this->assertNotContains([], array_column($assessments, 'details'), $context);
    }

    /**
     * @param  list<array<string, int|string|null>>  $rows
     */
    private function assertPrintedColumnsAddUp(array $rows, string $context): void
    {
        $charge = array_sum(array_map(intval(...), array_column($rows, 'administrative_charge')));
        $totals = AssessmentLiquidationTable::totals(AssessmentLiquidationTable::rows($rows));

        $this->assertSame(MoneyFactory::toWholeUnitDecimalString(YearAmounts::total($rows)), (string) ($totals['total'] + $charge), $context);
        $this->assertSame($totals['predial_bruto'], $totals['predial'] + $totals['predial_descuento'], $context);
        $this->assertSame($totals['total'], AssessmentLiquidationTable::persuasiveTotals($rows)['total'], $context);
        $this->assertSame($totals['total'], array_sum(array_column(AssessmentLiquidationTable::summaryRows($rows), 'total')), $context);
    }

    /**
     * @param  list<Assessment>  $assessments
     * @return list<array<string, int|string|null>>
     */
    private function allocate(array $assessments, ?string $charge = null): array
    {
        return (new YearAmounts)->allocate($assessments, $charge === null ? null : MoneyFactory::fromDecimalString($charge));
    }

    /**
     * @param  array<string, array<string, string>>  $details  by type
     */
    private function year(int $fiscalYear, array $details): Assessment
    {
        $rows = [];

        foreach ($details as $type => $amounts) {
            $rows[] = ['type' => $type, 'value' => $amounts['net_value'], 'total' => sprintf('%.2f', $amounts['net_value'] + ($amounts['interest'] ?? 0) - ($amounts['interest_discount'] ?? 0)), ...$amounts];
        }

        return $this->assessmentsOf([['fiscal_year' => $fiscalYear, 'details' => $rows]])[0];
    }
}
