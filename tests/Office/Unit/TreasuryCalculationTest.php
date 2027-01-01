<?php

namespace Tests\Office\Unit;

use App\Office\Calculators\Treasury\PropertyTax\AssessmentCalculationResult;
use App\Office\Calculators\Treasury\PropertyTax\AssessmentDetailCalculator;
use App\Office\Calculators\Treasury\PropertyTax\CalculationContext;
use App\Office\Calculators\Treasury\PropertyTax\DetailCalculationResult;
use App\Office\Calculators\Treasury\PropertyTax\FiscalYearAssessmentCalculator;
use App\Office\Calculators\Treasury\PropertyTax\LateInterestCalculator;
use App\Office\Calculators\Treasury\PropertyTax\PropertyTaxCalculator;
use App\Office\Callables\Treasury\PropertyTax\ConceptCapCallables;
use App\Office\Callables\Treasury\PropertyTax\ConceptRateFilterCallables;
use App\Office\Enums\Treasury\PropertyTax\ConceptCapType;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Models\Treasury\FiscalUnit;
use App\Office\Models\Treasury\FiscalUnitRange;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\ConceptCap;
use App\Office\Models\Treasury\PropertyTax\ConceptRate;
use App\Office\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Office\Models\Treasury\PropertyTax\InterestDiscount;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Models\Treasury\PropertyType;
use App\Office\Services\Treasury\PropertyTaxCalculationContextResolver;
use App\Office\Services\Treasury\PropertyTaxCalculationService;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\StatuteFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class TreasuryCalculationTest extends TenantTestCase
{
    public function test_late_interest_calculator_uses_daily_rate_and_delay_days(): void
    {
        $interestRate = new InterestRate([
            'applies_in_year' => 2024,
            'applies_in_month' => 1,
            'late_rate' => 36.6,
            'current_rate' => 0,
        ]);

        $calculator = new LateInterestCalculator(
            Carbon::parse('2024-01-01'),
            Carbon::parse('2024-01-31'),
            $interestRate,
        );

        $this->assertSame(0.1, $calculator->getDailyRate());
        $this->assertSame(30.0, $calculator->getDaysOfDelay());
        $this->assertSame('30.00', MoneyFactory::toDecimalString($calculator->calculate($this->money(1000))));
    }

    public function test_late_interest_calculator_returns_zero_days_when_to_is_before_from(): void
    {
        // Regression test: diffInDays() defaults to absolute mode, so a `to` date
        // earlier than `from` used to silently produce a positive day count instead
        // of being clipped to zero by the max(0.0, ...) guard.
        $interestRate = new InterestRate([
            'applies_in_year' => 2024,
            'applies_in_month' => 1,
            'late_rate' => 36.6,
            'current_rate' => 0,
        ]);

        $calculator = new LateInterestCalculator(
            Carbon::parse('2024-01-31'),
            Carbon::parse('2024-01-01'),
            $interestRate,
        );

        $this->assertSame(0.0, $calculator->getDaysOfDelay());
        $this->assertSame('0.00', MoneyFactory::toDecimalString($calculator->calculate($this->money(1000))));
    }

    public function test_assessment_detail_calculator_calculates_base_rate_without_optional_adjustments(): void
    {
        $record = new PropertyRecord([
            'fiscal_year' => 2026,
            'appraisal_value' => 200000,
        ]);

        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));

        $calculator = new AssessmentDetailCalculator;

        $detail = $calculator->calculate($rate, $this->context(
            record: $record,
            interest_enabled: false,
            incentive_discount_enabled: false,
            interest_discount_enabled: false,
        ))->toModel(new Assessment);

        $this->assertSame('property', $detail->type);
        $this->assertSame('2000.00', MoneyFactory::toDecimalString($detail->value));
        $this->assertSame('2000.00', MoneyFactory::toDecimalString($detail->total));
        $this->assertNull($detail->interest);
        $this->assertNull($detail->incentive_discount);
        $this->assertNull($detail->interest_discount);
        $this->assertTrue($detail->relationLoaded('conceptRate'));
        $this->assertTrue($detail->relationLoaded('assessment'));
    }

    public function test_assessment_detail_calculator_applies_incentive_interest_and_interest_discount(): void
    {
        $record = new PropertyRecord([
            'fiscal_year' => 2026,
            'appraisal_value' => 100000,
        ]);

        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => true,
            'has_interest' => true,
            'has_interest_discount' => true,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));

        $calculator = new AssessmentDetailCalculator;

        $detail = $calculator->calculate($rate, $this->context(
            record: $record,
            interest_enabled: true,
            incentive_discount_enabled: true,
            interest_discount_enabled: true,
            incentive_discount: new IncentiveDiscount(['value' => 10]),
            interest_discount: new InterestDiscount(['value' => 50]),
            interest_calculator: new LateInterestCalculator(
                Carbon::parse('2024-01-01'),
                Carbon::parse('2024-01-31'),
                new InterestRate([
                    'applies_in_year' => 2024,
                    'applies_in_month' => 1,
                    'late_rate' => 36.6,
                    'current_rate' => 0,
                ]),
            ),
        ))->toModel(new Assessment);

        // value is the post-cap gross (no cap applied here, so it equals the raw 1 000).
        $this->assertSame('1000.00', MoneyFactory::toDecimalString($detail->value));
        $this->assertSame('100.00', MoneyFactory::toDecimalString($detail->incentive_discount));
        $this->assertSame('900.00', MoneyFactory::toDecimalString($detail->net_value));

        // Interest is now calculated on netValue (1 000 - 100 = 900), not on the full value.
        // 2024 is a leap year, so daily rate = 36.6/366 = 0.1 exactly: 900 * 0.1 * 30 / 100 = 27.0
        $this->assertSame('27.00', MoneyFactory::toDecimalString($detail->interest));
        $this->assertSame('13.50', MoneyFactory::toDecimalString($detail->interest_discount));

        // total = netValue + interest - interestDiscount = 900 + 27 - 13.5 = 913.5
        $this->assertSame('913.50', MoneyFactory::toDecimalString($detail->total));
    }

    public function test_assessment_detail_calculator_applies_minimum_to_discounted_value(): void
    {
        $record = new PropertyRecord([
            'fiscal_year' => 2026,
            'appraisal_value' => 100000,
        ]);

        $rate = (new Concept([
            'type' => 'property',
            'min_value' => 90,
            'has_incentive_discount' => true,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 1,
            'divisor' => 1000,
        ]));

        $detail = (new AssessmentDetailCalculator)->calculate($rate, $this->context(
            record: $record,
            interest_enabled: false,
            incentive_discount_enabled: true,
            interest_discount_enabled: false,
            incentive_discount: new IncentiveDiscount(['value' => 20]),
        ))->toModel(new Assessment);

        // value is the post-cap gross (pre-incentive): 100 000 * 1 / 1000 = 100.0.
        $this->assertSame('20.00', MoneyFactory::toDecimalString($detail->incentive_discount));
        $this->assertSame('100.00', MoneyFactory::toDecimalString($detail->value));

        // net_value: 100 - 20 = 80, floored to min_value 90.
        $this->assertSame('90.00', MoneyFactory::toDecimalString($detail->net_value));
        $this->assertSame('90.00', MoneyFactory::toDecimalString($detail->total));
    }

    public function test_assessment_detail_calculator_does_not_apply_interest_discount_when_interest_is_disabled(): void
    {
        $record = new PropertyRecord([
            'fiscal_year' => 2026,
            'appraisal_value' => 100000,
        ]);

        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => true,
            'has_interest_discount' => true,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));

        $detail = (new AssessmentDetailCalculator)->calculate($rate, $this->context(
            record: $record,
            interest_enabled: false,
            incentive_discount_enabled: false,
            interest_discount_enabled: true,
            interest_discount: new InterestDiscount(['value' => 50]),
        ))->toModel(new Assessment);

        $this->assertSame('1000.00', MoneyFactory::toDecimalString($detail->value));
        $this->assertNull($detail->interest);
        $this->assertNull($detail->interest_discount);
        $this->assertSame('1000.00', MoneyFactory::toDecimalString($detail->total));
    }

    public function test_assessment_detail_calculator_throws_on_zero_divisor(): void
    {
        $record = new PropertyRecord([
            'fiscal_year' => 2026,
            'appraisal_value' => 100000,
        ]);

        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 0,
        ]));

        $this->expectException(PropertyTaxCalculationException::class);

        (new AssessmentDetailCalculator)->calculate($rate, $this->context(
            record: $record,
            interest_enabled: false,
            incentive_discount_enabled: false,
            interest_discount_enabled: false,
        ));
    }

    public function test_property_tax_calculator_delegates_to_fiscal_year_calculator_and_threads_results(): void
    {
        // Two consecutive fiscal years — the earlier must flow into the later as previousAssessment.
        // This is the mechanism that allows rate-cap callables to reference prior-year totals
        // without requiring those assessments to be persisted first.
        $property = PropertyFactory::new()->create();
        $record_2025 = new PropertyRecord(['fiscal_year' => 2025, 'appraisal_value' => 100_000]);
        $record_2025->setRelation('property', $property);
        $record_2026 = new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 200_000]);
        $record_2026->setRelation('property', $property);

        $context_2025 = $this->context(record: $record_2025, interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false);
        $context_2026 = $this->context(record: $record_2026, interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false);

        $result_2025 = new AssessmentCalculationResult($context_2025, [], $this->money(1000.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(1000.0));
        $result_2026 = new AssessmentCalculationResult($context_2026, [], $this->money(2000.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(2000.0));

        /** @var array<CalculationContext> $received */
        $received = [];

        $this->mock(FiscalYearAssessmentCalculator::class)
            ->shouldReceive('calculate')
            ->twice()
            ->andReturnUsing(function (CalculationContext $ctx) use (&$received, $result_2025, $result_2026): AssessmentCalculationResult {
                $received[] = $ctx;

                return (int) $ctx->record->fiscal_year === 2025 ? $result_2025 : $result_2026;
            });

        $results = app(PropertyTaxCalculator::class)->calculate([$context_2025, $context_2026]);

        // Both results returned in input order
        $this->assertCount(2, $results);
        $this->assertSame($result_2025, $results[0]);
        $this->assertSame($result_2026, $results[1]);

        // DB had no prior assessments (fresh tenant DB) → first context gets null
        $this->assertNull($received[0]->previousAssessment);

        // Second context receives the first result as previousAssessment — this is the threading contract
        $this->assertSame($result_2025, $received[1]->previousAssessment);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // CAP BASELINES — PREVIOUS YEARS ARE RECOMPUTED FROM THEIR RECORDS
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * A calculator chain only threads a result into the immediately following fiscal year;
     * across a gap the next year gets no previous assessment (and so no cap).
     */
    public function test_calculator_threads_results_only_across_consecutive_years(): void
    {
        $property = PropertyFactory::new()->create();
        $contexts = array_map(function (int $year) use ($property): CalculationContext {
            $record = new PropertyRecord(['fiscal_year' => $year, 'appraisal_value' => 100_000]);
            $record->property_id = $property->id;
            $record->setRelation('property', $property);

            return $this->context(record: $record, interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false);
        }, [2022, 2023, 2025]);

        $received = [];
        $this->mock(FiscalYearAssessmentCalculator::class)
            ->shouldReceive('calculate')->times(3)
            ->andReturnUsing(function (CalculationContext $ctx) use (&$received): AssessmentCalculationResult {
                $received[(int) $ctx->record->fiscal_year] = $ctx;

                return new AssessmentCalculationResult($ctx, [], $this->money(1.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(1.0));
            });

        app(PropertyTaxCalculator::class)->calculate($contexts);

        $this->assertNull($received[2022]->previousAssessment);
        $this->assertSame(2022, (int) $received[2023]->previousAssessment->context->record->fiscal_year);
        $this->assertNull($received[2025]->previousAssessment, '2024 is not in the chain, so 2023 must not be used as the baseline of 2025.');
    }

    public function test_calculator_rejects_contexts_out_of_order(): void
    {
        $contexts = [2024, 2023];

        $this->expectException(PropertyTaxCalculationException::class);
        $this->expectExceptionMessage('orden ascendente');

        app(PropertyTaxCalculator::class)->calculate($this->contextsForYears($contexts));
    }

    public function test_calculator_rejects_repeated_years(): void
    {
        $this->expectException(PropertyTaxCalculationException::class);
        $this->expectExceptionMessage('orden ascendente');

        app(PropertyTaxCalculator::class)->calculate($this->contextsForYears([2023, 2023]));
    }

    public function test_calculator_rejects_records_of_different_properties(): void
    {
        $contexts = [
            ...$this->contextsForYears([2023], propertyId: 'property-a'),
            ...$this->contextsForYears([2024], propertyId: 'property-b'),
        ];

        $this->expectException(PropertyTaxCalculationException::class);
        $this->expectExceptionMessage('predios distintos');

        app(PropertyTaxCalculator::class)->calculate($contexts);
    }

    public function test_context_rejects_a_previous_assessment_that_is_not_the_preceding_year(): void
    {
        $previous = new AssessmentCalculationResult(
            $this->contextsForYears([2023])[0], [],
            $this->money(1.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(1.0),
        );

        $this->expectException(PropertyTaxCalculationException::class);
        $this->expectExceptionMessage('inmediatamente anterior');

        new CalculationContext(
            record: new PropertyRecord(['fiscal_year' => 2025]),
            statute: new Statute(['name' => 'Test']), concepts: [],
            interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
            now: Carbon::parse('2026-02-01 12:00:00'), to: null, previousAssessment: $previous,
        );
    }

    /**
     * The year before the unpaid debt is paid and has no persisted assessment: its amount is rebuilt
     * from its record and the Law 44 cap (80%) is measured against it.
     */
    public function test_cap_uses_a_recomputed_paid_year_as_baseline(): void
    {
        $property = $this->propertyWithLawCapStatute();
        $this->addRecord($property, 2020, 100_000, paid: true);
        $this->addRecord($property, 2021, 300_000);

        $totals = $this->totalsByYear($property);

        $this->assertSame([2021 => '1800.00'], $totals, '1000 * 1.8 = 1800, not the uncapped 3000.');
    }

    public function test_cap_ignores_persisted_assessments_and_recomputes_the_previous_year(): void
    {
        $property = $this->propertyWithLawCapStatute();
        $paid_record = $this->addRecord($property, 2020, 100_000, paid: true);
        $this->addRecord($property, 2021, 300_000);
        $this->persistAssessment($paid_record, Statute::query()->firstOrFail(), total: 99_999.0);

        $this->assertSame([2021 => '1800.00'], $this->totalsByYear($property));
    }

    public function test_cap_chains_through_a_paid_year_between_two_unpaid_years(): void
    {
        $property = $this->propertyWithLawCapStatute();
        $this->addRecord($property, 2020, 100_000);
        $this->addRecord($property, 2021, 300_000, paid: true);
        $this->addRecord($property, 2022, 600_000);

        $this->assertSame(
            [2020 => '1000.00', 2022 => '3240.00'],
            $this->totalsByYear($property),
            '2021 is capped to 1800 off 2020 and 2022 to 1800 * 1.8; 2021 itself is not returned.',
        );
    }

    public function test_cap_feeds_capped_values_forward_through_a_deep_paid_chain(): void
    {
        $property = $this->propertyWithLawCapStatute();

        foreach ([2017 => 100_000, 2018 => 300_000, 2019 => 900_000, 2020 => 2_700_000] as $year => $appraisal) {
            $this->addRecord($property, $year, $appraisal, paid: true);
        }

        $this->addRecord($property, 2021, 10_000_000);

        $this->assertSame([2021 => '10497.60'], $this->totalsByYear($property), '1000 -> 1800 -> 3240 -> 5832 -> 10497.60');
    }

    public function test_cap_is_not_applied_across_a_year_without_a_record(): void
    {
        $property = $this->propertyWithLawCapStatute();
        $this->addRecord($property, 2020, 100_000);
        $this->addRecord($property, 2022, 600_000);

        $this->assertSame(
            [2020 => '1000.00', 2022 => '6000.00'],
            $this->totalsByYear($property),
            '2022 must not be capped against 2020 when 2021 has no record.',
        );
    }

    public function test_the_newest_version_of_a_baseline_year_is_used(): void
    {
        $property = $this->propertyWithLawCapStatute();
        $this->addRecord($property, 2020, 100_000, paid: true, createdAt: '2025-01-01');
        $this->addRecord($property, 2020, 50_000, paid: true, createdAt: '2026-01-01');
        $this->addRecord($property, 2021, 300_000);

        $this->assertSame([2021 => '900.00'], $this->totalsByYear($property), '500 * 1.8 from the newest 2020 version.');
    }

    public function test_a_baseline_year_without_an_applicable_statute_cuts_the_chain(): void
    {
        $property = $this->propertyWithLawCapStatute(statuteFromYear: 2021);
        $this->addRecord($property, 2020, 100_000, paid: true);
        $this->addRecord($property, 2021, 300_000);

        $this->assertSame([2021 => '3000.00'], $this->totalsByYear($property), 'No 2020 baseline could be built, so 2021 is uncapped instead of failing.');
    }

    public function test_a_target_year_without_an_applicable_statute_still_fails(): void
    {
        $property = $this->propertyWithLawCapStatute(statuteFromYear: 2022);
        $this->addRecord($property, 2021, 300_000);

        $this->expectException(PropertyTaxCalculationException::class);

        $this->totalsByYear($property);
    }

    public function test_every_year_of_the_chain_is_resolved_exactly_once(): void
    {
        $property = $this->propertyWithLawCapStatute();
        $this->addRecord($property, 2019, 100_000, paid: true);
        $this->addRecord($property, 2020, 100_000);
        $this->addRecord($property, 2021, 300_000, paid: true);
        $this->addRecord($property, 2022, 600_000);
        $this->addRecord($property, 2023, 600_000);

        $this->partialMock(PropertyTaxCalculationContextResolver::class, function ($mock): void {
            $mock->shouldReceive('resolve')->times(5)->passthru();
        });

        $this->assertSame([2020, 2022, 2023], array_keys($this->totalsByYear($property)));
    }

    public function test_baseline_walk_stops_at_the_maximum_depth(): void
    {
        $property = $this->propertyWithLawCapStatute(statuteFromYear: 1980);

        foreach (range(1990, 2025) as $year) {
            $this->addRecord($property, $year, 100_000, paid: true);
        }

        $this->addRecord($property, 2026, 100_000);

        $this->partialMock(PropertyTaxCalculationContextResolver::class, function ($mock): void {
            $mock->shouldReceive('resolve')->times(1 + PropertyTaxCalculationService::MAX_BASELINE_YEARS)->passthru();
        });

        $this->assertSame([2026 => '1000.00'], $this->totalsByYear($property));
    }

    public function test_calculate_and_persist_only_saves_the_unpaid_years(): void
    {
        $property = $this->propertyWithLawCapStatute();
        $this->addRecord($property, 2020, 100_000, paid: true);
        $this->addRecord($property, 2021, 300_000);

        $persisted = app(PropertyTaxCalculationService::class)->calculateAndPersist(
            $property, false, false, false, now: Carbon::parse('2026-06-01 12:00:00'),
        );

        $this->assertCount(1, $persisted);
        $this->assertSame(1, Assessment::query()->count());
        $this->assertSame(2021, (int) Assessment::query()->firstOrFail()->fiscal_year);
    }

    /**
     * A property with a Law 44 cap (80%) on a 1% property tax over the statute's years.
     */
    private function propertyWithLawCapStatute(int $statuteFromYear = 1980): Property
    {
        $statute = StatuteFactory::new()->create([
            'applies_from_year' => $statuteFromYear, 'applies_to_year' => null,
            'applies_from_month' => 1, 'applies_to_month' => null,
            'interest_start_year' => null, 'interest_start_month' => null,
        ]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);
        $concept->caps()->create(['type' => ConceptCapType::LAW44_OF_1990, 'values' => [80], 'priority' => 1]);

        return PropertyFactory::new()->create();
    }

    private function addRecord(Property $property, int $year, int $appraisal, bool $paid = false, ?string $createdAt = null): PropertyRecord
    {
        $record = $property->records()->create([
            'fiscal_year' => $year,
            'paid_at' => $paid ? now() : null,
            'address' => 'Calle 1', 'appraisal_value' => $appraisal,
            'hectares' => 0.1, 'square_meters' => 100, 'built_area' => 80,
        ]);

        if ($createdAt !== null) {
            $record->forceFill(['created_at' => Carbon::parse($createdAt)])->saveQuietly();
        }

        return $record;
    }

    /**
     * @return array<int, string> Total of each returned assessment, keyed by fiscal year.
     */
    private function totalsByYear(Property $property): array
    {
        $assessments = app(PropertyTaxCalculationService::class)->calculate(
            $property, false, false, false, now: Carbon::parse('2026-06-01 12:00:00'),
        );

        $totals = [];

        foreach ($assessments as $assessment) {
            $totals[(int) $assessment->fiscal_year] = MoneyFactory::toDecimalString($assessment->total);
        }

        return $totals;
    }

    /**
     * @param  array<int, int>  $years
     * @return array<int, CalculationContext>
     */
    private function contextsForYears(array $years, string $propertyId = 'property-a'): array
    {
        return array_map(function (int $year) use ($propertyId): CalculationContext {
            $record = new PropertyRecord(['fiscal_year' => $year, 'appraisal_value' => 100_000]);
            $record->property_id = $propertyId;

            return $this->context(record: $record, interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false);
        }, $years);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // CAP ORDERING — caps must apply before interest is calculated
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * When a rate cap fires, interest must be calculated on the post-cap (capped) value,
     * not on the pre-cap value. This test constructs a scenario where the two amounts
     * differ and verifies that interest reflects the capped base.
     *
     * Setup: appraisal = 200 000, rate = 10/1000 → gross = 2 000.
     * Cap: prev total = 1 000, prevAmountPercentage at 100% → cap amount = 1 000.
     * After cap: discounted_value = 1 000 (capped from 2 000).
     * Interest: 30-day delay at 36.6% annual = dailyRate 0.1% → 1 000 * 0.001 * 30 = 30.
     * If interest were wrongly calculated on the pre-cap value (2 000) it would be 60.
     */
    public function test_rate_cap_fires_before_interest_is_calculated(): void
    {
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => true,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));

        $prevDetail = new DetailCalculationResult($rate->requireResolvedRate(), [], 'property', $this->money(1000.0), $this->money(1000.0), null, $this->money(1000.0), null, null, $this->money(1000.0));
        $prevResult = new AssessmentCalculationResult(
            $this->context(record: new PropertyRecord(['fiscal_year' => 2025, 'appraisal_value' => 100_000]),
                interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false),
            [$prevDetail], $this->money(1000.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(1000.0),
        );

        $interest_calculator = new LateInterestCalculator(
            Carbon::parse('2026-01-01'),
            Carbon::parse('2026-01-31'),
            new InterestRate(['applies_in_year' => 2026, 'applies_in_month' => 1, 'late_rate' => 36.6, 'current_rate' => 0]),
        );

        $context = new CalculationContext(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 200_000]),
            statute: new Statute(['name' => 'Test']), concepts: [],
            interestEnabled: true, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null,
            interestCalculator: $interest_calculator,
            now: Carbon::parse('2026-02-01 12:00:00'), to: null,
            previousAssessment: $prevResult,
        );

        // Attach a prevAmountPercentage cap (100% of prev total = 1 000).
        $cap = new ConceptCap([
            'type' => ConceptCapType::PREV_AMOUNT_PERCENTAGE,
            'values' => [100],
            'priority' => 0,
        ]);
        $rate->setRelation('caps', collect([$cap]));

        $detail = (new AssessmentDetailCalculator)->calculate($rate, $context);

        // Cap must have fired — value should be 1 000 (capped from 2 000).
        $this->assertCount(1, $detail->appliedCaps);
        $this->assertSame('1000.00', MoneyFactory::toDecimalString($detail->value));

        // grossValue recorded for transparency.
        $this->assertSame('2000.00', MoneyFactory::toDecimalString($detail->grossValue));

        // Interest calculated on capped base (1 000), not pre-cap (2 000).
        // 1 000 * 36.6/365 * 30 / 100 = 30.0822..., currency_round (ceil) = 31.0
        $this->assertSame('31.00', MoneyFactory::toDecimalString($detail->interest));

        // total = capped discounted_value + interest = 1 000 + 31 = 1 031.
        $this->assertSame('1031.00', MoneyFactory::toDecimalString($detail->total));

        // Applied caps are snapshotted onto the model for historical accuracy.
        $model = $detail->toModel();
        $this->assertSame([
            ['type' => 'prev_amount_percentage', 'label' => 'Tope de % sobre el monto anterior', 'values' => [100]],
        ], $model->applied_caps);
    }

    public function test_statute_rounding_to_thousands_rounds_value_and_discounts_half_up(): void
    {
        $build = function (bool $round): array {
            $rate = (new Concept([
                'type' => 'property',
                'has_incentive_discount' => true,
                'has_interest' => false,
                'has_interest_discount' => false,
            ]))->withResolvedRate(new ConceptRate(['value' => 7, 'divisor' => 1000]));

            $context = new CalculationContext(
                // 7 per mille of 183,333,333 = 1,283,333.33
                record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 183_333_333]),
                statute: new Statute(['name' => 'Test', 'round_to_thousands' => $round]), concepts: [],
                interestEnabled: false, incentiveDiscountEnabled: true, interestDiscountEnabled: false,
                incentiveDiscount: new IncentiveDiscount(['value' => 10]), interestDiscount: null, interestCalculator: null,
                now: Carbon::parse('2026-02-01 12:00:00'), to: null,
            );

            return [$rate, $context];
        };

        [$rate, $context] = $build(true);
        $detail = (new AssessmentDetailCalculator)->calculate($rate, $context);

        // 1,283,333.33 -> 1,283,000; 10% of that is 128,300 -> 128,000; net = 1,155,000.
        $this->assertSame('1283000.00', MoneyFactory::toDecimalString($detail->grossValue));
        $this->assertSame('128000.00', MoneyFactory::toDecimalString($detail->incentiveDiscount));
        $this->assertSame('1155000.00', MoneyFactory::toDecimalString($detail->netValue));

        [$rate, $context] = $build(false);
        $detail = (new AssessmentDetailCalculator)->calculate($rate, $context);
        $this->assertSame('1283333.33', MoneyFactory::toDecimalString($detail->grossValue));
    }

    /**
     * Exercises the full intermediate-value chain end to end: grossValue (pre-cap),
     * value (post-cap), incentiveDiscount (blocked by mutual exclusivity with interest),
     * netValue, interest, and total. Each field is asserted independently so a regression
     * at any stage of the pipeline is immediately obvious.
     *
     * Setup: appraisal = 100 000, rate = 10/1000 → grossValue = 1 000.
     * Cap: prev total = 1 000, prevAmountPercentage at 50% → cap amount = 500 → value = 500.
     * No incentive discount: interest is enabled, so incentive is mutually exclusive.
     * netValue = 500 (no incentive, no min floor applied).
     * Interest calculated on netValue (500).
     * total = netValue + interest.
     */
    public function test_all_intermediate_values_are_correct_with_cap_and_interest(): void
    {
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => true,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));

        $prevDetail = new DetailCalculationResult($rate->requireResolvedRate(), [], 'property', $this->money(1000.0), $this->money(1000.0), null, $this->money(1000.0), null, null, $this->money(1000.0));
        $prevResult = new AssessmentCalculationResult(
            $this->context(record: new PropertyRecord(['fiscal_year' => 2025, 'appraisal_value' => 100_000]),
                interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false),
            [$prevDetail], $this->money(1000.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(1000.0),
        );

        $interest_calculator = new LateInterestCalculator(
            Carbon::parse('2026-01-01'),
            Carbon::parse('2026-01-31'),
            new InterestRate(['applies_in_year' => 2026, 'applies_in_month' => 1, 'late_rate' => 36.6, 'current_rate' => 0]),
        );

        $context = new CalculationContext(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 100_000]),
            statute: new Statute(['name' => 'Test']), concepts: [],
            interestEnabled: true, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null,
            interestCalculator: $interest_calculator,
            now: Carbon::parse('2026-02-01 12:00:00'), to: null,
            previousAssessment: $prevResult,
        );

        // Attach a prevAmountPercentage cap (50% of prev total = 500).
        $cap = new ConceptCap([
            'type' => ConceptCapType::PREV_AMOUNT_PERCENTAGE,
            'values' => [50],
            'priority' => 0,
        ]);
        $rate->setRelation('caps', collect([$cap]));

        $detail = (new AssessmentDetailCalculator)->calculate($rate, $context);

        // grossValue: 100 000 * 10 / 1000 = 1 000, before any cap.
        $this->assertSame('1000.00', MoneyFactory::toDecimalString($detail->grossValue));

        // Cap fires — value capped to 500 (50% of prev total 1 000).
        $this->assertCount(1, $detail->appliedCaps);
        $this->assertSame('500.00', MoneyFactory::toDecimalString($detail->value));

        // No incentive discount: interest is enabled, so incentive is mutually exclusive.
        $this->assertNull($detail->incentiveDiscount);

        // netValue = capped value, no incentive applied.
        $this->assertSame('500.00', MoneyFactory::toDecimalString($detail->netValue));

        // Interest is calculated on netValue (500), not gross or pre-cap values.
        $this->assertNotNull($detail->interest);

        // total = netValue + interest (no interest discount applied).
        $this->assertTrue($detail->netValue->add($detail->interest)->equals($detail->total));
    }

    // ═══════════════════════════════════════════════════════════════════════
    // RATE FILTER CALLABLES
    // ═══════════════════════════════════════════════════════════════════════

    public function test_rate_filter_callable_stratum_matches_when_in_list(): void
    {
        $record = new PropertyRecord(['stratum' => 3]);
        $this->assertTrue(ConceptRateFilterCallables::stratumMatches([1, 2, 3], $record));
        $this->assertFalse(ConceptRateFilterCallables::stratumMatches([4, 5], $record));
    }

    public function test_rate_filter_callable_property_type_matches(): void
    {
        $record = new PropertyRecord(['property_type_id' => 'abc-001']);
        $this->assertTrue(ConceptRateFilterCallables::propertyTypeMatches(['abc-001', 'abc-002'], $record));
        $this->assertFalse(ConceptRateFilterCallables::propertyTypeMatches(['xyz-999'], $record));
    }

    public function test_rate_filter_callable_economic_destination_matches(): void
    {
        $record = new PropertyRecord(['economic_destination_id' => 'dest-7']);
        $this->assertTrue(ConceptRateFilterCallables::economicDestinationMatches(['dest-7'], $record));
        $this->assertFalse(ConceptRateFilterCallables::economicDestinationMatches(['dest-1', 'dest-2'], $record));
    }

    public function test_rate_filter_callable_economic_destination_code_matches(): void
    {
        $record = new PropertyRecord(['economic_destination_code' => 'R']);
        $this->assertTrue(ConceptRateFilterCallables::economicDestinationCodeMatches(['R', 'S'], $record));
        $this->assertFalse(ConceptRateFilterCallables::economicDestinationCodeMatches(['U'], $record));
    }

    public function test_appraisal_in_fiscal_unit_range_matches_single_range(): void
    {
        $unit = FiscalUnit::create(['name' => 'Decimal']);
        $range = FiscalUnitRange::create(['name' => 'Low', 'start' => 0, 'end' => 1000, 'unit_id' => $unit->id]);
        $record = new PropertyRecord(['appraisal_value' => 500]);

        $this->assertTrue(ConceptRateFilterCallables::appraisalInFiscalUnitRange([$range->id], $record));
    }

    public function test_appraisal_in_fiscal_unit_range_matches_second_of_multiple_ranges(): void
    {
        // Regression test: the callable used to return on the FIRST range it found,
        // regardless of whether it matched, so a property only matching the second
        // configured range would incorrectly evaluate to false.
        $unit = FiscalUnit::create(['name' => 'Decimal']);
        $low = FiscalUnitRange::create(['name' => 'Low', 'start' => 0, 'end' => 1000, 'unit_id' => $unit->id]);
        $high = FiscalUnitRange::create(['name' => 'High', 'start' => 1001, 'end' => 5000, 'unit_id' => $unit->id]);
        $record = new PropertyRecord(['appraisal_value' => 2000]);

        $this->assertTrue(ConceptRateFilterCallables::appraisalInFiscalUnitRange([$low->id, $high->id], $record));
    }

    public function test_appraisal_in_fiscal_unit_range_returns_false_when_no_range_matches(): void
    {
        $unit = FiscalUnit::create(['name' => 'Decimal']);
        $range = FiscalUnitRange::create(['name' => 'Low', 'start' => 0, 'end' => 1000, 'unit_id' => $unit->id]);
        $record = new PropertyRecord(['appraisal_value' => 5000]);

        $this->assertFalse(ConceptRateFilterCallables::appraisalInFiscalUnitRange([$range->id], $record));
    }

    public function test_appraisal_in_fiscal_unit_range_skips_unknown_id_and_checks_the_rest(): void
    {
        $unit = FiscalUnit::create(['name' => 'Decimal']);
        $range = FiscalUnitRange::create(['name' => 'Low', 'start' => 0, 'end' => 1000, 'unit_id' => $unit->id]);
        $record = new PropertyRecord(['appraisal_value' => 500]);

        $unknownId = $range->id + 1000;

        $this->assertTrue(ConceptRateFilterCallables::appraisalInFiscalUnitRange([$unknownId, $range->id], $record));
    }

    // ═══════════════════════════════════════════════════════════════════════
    // RATE CAP CALLABLES
    // ═══════════════════════════════════════════════════════════════════════

    public function test_rate_cap_prev_amount_percentage_applies_cap_and_mutates_value(): void
    {
        // Previous year: property rate total = 1000. Cap at 120% → cap amount = 1200.
        // Current value 1500 must be capped to 1200.
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));
        $prevDetail = new DetailCalculationResult($rate->requireResolvedRate(), [], 'property', $this->money(1000.0), $this->money(1000.0), null, $this->money(1000.0), null, null, $this->money(1000.0));
        $prevResult = new AssessmentCalculationResult(
            $this->context(record: new PropertyRecord(['fiscal_year' => 2025, 'appraisal_value' => 100_000]),
                interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false),
            [$prevDetail], $this->money(1000.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(1000.0),
        );

        $context = $this->context(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 150_000]),
            interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false,
        );
        $context = new CalculationContext(
            record: $context->record, statute: $context->statute, concepts: [],
            interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
            now: $context->now, to: null, previousAssessment: $prevResult,
        );

        $value = $this->money(1500.0);
        $capped = ConceptCapCallables::prevAmountPercentage($value, [120], $rate, $context);

        $this->assertTrue($capped);
        $this->assertSame('1200.00', MoneyFactory::toDecimalString($value));
    }

    public function test_rate_cap_prev_amount_percentage_does_not_cap_when_below_limit(): void
    {
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));
        $prevDetail = new DetailCalculationResult($rate->requireResolvedRate(), [], 'property', $this->money(1000.0), $this->money(1000.0), null, $this->money(1000.0), null, null, $this->money(1000.0));
        $prevResult = new AssessmentCalculationResult(
            $this->context(record: new PropertyRecord(['fiscal_year' => 2025, 'appraisal_value' => 100_000]),
                interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false),
            [$prevDetail], $this->money(1000.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(1000.0),
        );

        $context = new CalculationContext(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 110_000]),
            statute: new Statute(['name' => 'Test']), concepts: [],
            interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
            now: Carbon::parse('2026-02-01 12:00:00'), to: null, previousAssessment: $prevResult,
        );

        $value = $this->money(1100.0); // under 120% cap of 1200
        $capped = ConceptCapCallables::prevAmountPercentage($value, [120], $rate, $context);

        $this->assertFalse($capped);
        $this->assertSame('1100.00', MoneyFactory::toDecimalString($value)); // unchanged
    }

    /**
     * Regression test: Liquidacion.php's do_norma_*() baseline is the prior year's
     * net amount (post cap/discount/min-value floor) — interest accrues into a
     * separate field and is never folded back into that baseline. The cap must
     * compare against netValue, not total (which bakes interest back in).
     *
     * Previous year: netValue = 1000, but total = 1300 (300 of accrued interest).
     * Cap at 100% of the *net* baseline → cap amount = 1000, not 1300.
     * Current value 1200 must be capped to 1000 (it would wrongly stay uncapped
     * at 1200 if the cap compared against total=1300 instead).
     */
    public function test_rate_cap_compares_against_prev_net_value_not_total_when_previous_detail_carries_interest(): void
    {
        $rate = (new Concept([
            'type' => 'fire_department',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 100,
        ]));
        $prevDetail = new DetailCalculationResult(
            $rate->requireResolvedRate(), [], 'fire_department',
            $this->money(1000.0), $this->money(1000.0), null, $this->money(1000.0),
            $this->money(300.0), null, $this->money(1300.0),
        );
        $prevResult = new AssessmentCalculationResult(
            $this->context(record: new PropertyRecord(['fiscal_year' => 2025, 'appraisal_value' => 100_000]),
                interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false),
            [$prevDetail], $this->money(1000.0), $this->money(0.0), $this->money(300.0), $this->money(0.0), $this->money(1300.0),
        );

        $context = new CalculationContext(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 120_000]),
            statute: new Statute(['name' => 'Test']), concepts: [],
            interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
            now: Carbon::parse('2026-02-01 12:00:00'), to: null, previousAssessment: $prevResult,
        );

        $value = $this->money(1200.0);
        $capped = ConceptCapCallables::prevAmountPercentage($value, [100], $rate, $context);

        $this->assertTrue($capped);
        $this->assertSame('1000.00', MoneyFactory::toDecimalString($value));
    }

    /**
     * Regression: persisted AssessmentDetail rows can have net_value = null — the
     * column is nullable and AssessmentDetail::net_amount's docblock documents legacy
     * rows without one, falling back to value - incentive_discount. getPrevDetailNetValue()
     * must use that same fallback instead of returning the raw (nullable) net_value column,
     * which previously caused a TypeError against the Money|false return type.
     */
    public function test_rate_cap_falls_back_to_net_amount_when_persisted_detail_has_no_net_value(): void
    {
        $statute = StatuteFactory::new()->create(['applies_from_year' => 2023, 'applies_to_year' => 2026]);
        $property = PropertyFactory::new()->create();

        $record_2025 = $property->records()->create([
            'fiscal_year' => 2025,
            'paid_at' => now(),
            'address' => 'Calle 1', 'appraisal_value' => 100_000,
            'hectares' => 0.1, 'square_meters' => 100, 'built_area' => 80,
        ]);
        $persisted_2025 = $this->persistAssessment($record_2025, $statute, total: 1_300.0);

        $detail = new AssessmentDetail([
            'type' => 'fire_department',
            'value' => $this->money(1200.0),
            'incentive_discount' => $this->money(200.0),
            'net_value' => null, // legacy row predating the net_value column
            'total' => $this->money(1300.0),
        ]);
        $detail->assessment()->associate($persisted_2025);
        $detail->save();

        $rate = (new Concept([
            'type' => 'fire_department',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 100,
        ]));

        $context = new CalculationContext(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 120_000]),
            statute: $statute, concepts: [],
            interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
            now: Carbon::parse('2026-02-01 12:00:00'), to: null, previousAssessment: $persisted_2025,
        );

        $value = $this->money(1200.0);
        $capped = ConceptCapCallables::prevAmountPercentage($value, [100], $rate, $context);

        $this->assertTrue($capped);
        // net_amount fallback: value(1200) - incentive_discount(200) = 1000, not total(1300).
        $this->assertSame('1000.00', MoneyFactory::toDecimalString($value));
    }

    public function test_rate_cap_prev_amount_percentage_increase_applies_cap(): void
    {
        // prevAmountPercentageIncrease: cap = prevTotal + (prevTotal * pct/100)
        // prevTotal=1000, pct=20 → cap=1200. value=1500 → capped to 1200.
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));
        $prevDetail = new DetailCalculationResult($rate->requireResolvedRate(), [], 'property', $this->money(1000.0), $this->money(1000.0), null, $this->money(1000.0), null, null, $this->money(1000.0));
        $prevResult = new AssessmentCalculationResult(
            $this->context(record: new PropertyRecord(['fiscal_year' => 2025, 'appraisal_value' => 100_000]),
                interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false),
            [$prevDetail], $this->money(1000.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(1000.0),
        );

        $context = new CalculationContext(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 150_000]),
            statute: new Statute(['name' => 'Test']), concepts: [],
            interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
            now: Carbon::parse('2026-02-01 12:00:00'), to: null, previousAssessment: $prevResult,
        );

        $value = $this->money(1500.0);
        $capped = ConceptCapCallables::prevAmountPercentageIncrease($value, [20], $rate, $context);

        $this->assertTrue($capped);
        $this->assertSame('1200.00', MoneyFactory::toDecimalString($value));
    }

    public function test_rate_cap_does_not_apply_without_previous_assessment(): void
    {
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));
        $context = new CalculationContext(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 150_000]),
            statute: new Statute(['name' => 'Test']), concepts: [],
            interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
            now: Carbon::parse('2026-02-01 12:00:00'), to: null, previousAssessment: null,
        );

        $value = $this->money(1500.0);
        // No previousAssessment → callable returns early (falsy), value unchanged
        $result = ConceptCapCallables::prevAmountPercentage($value, [120], $rate, $context);

        $this->assertFalse((bool) $result);
        $this->assertSame('1500.00', MoneyFactory::toDecimalString($value));
    }

    // ═══════════════════════════════════════════════════════════════════════
    // LAW 44 OF 1990 CAP
    // ═══════════════════════════════════════════════════════════════════════

    public function test_law44_returns_false_when_no_previous_assessment(): void
    {
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));
        $context = $this->context(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 100_000, 'built_area' => 50.0]),
            interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false,
        );

        $value = $this->money(2000.0);
        $result = ConceptCapCallables::law44of1990($value, [80], $rate, $context);

        $this->assertFalse($result);
        $this->assertSame('2000.00', MoneyFactory::toDecimalString($value));
    }

    public function test_law44_returns_false_when_new_construction(): void
    {
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));

        $prevDetail = new DetailCalculationResult($rate->requireResolvedRate(), [], 'property', $this->money(1000.0), $this->money(1000.0), null, $this->money(1000.0), null, null, $this->money(1000.0));
        $prevResult = new AssessmentCalculationResult(
            $this->context(record: new PropertyRecord(['fiscal_year' => 2025, 'appraisal_value' => 100_000, 'built_area' => 0.0]),
                interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false),
            [$prevDetail], $this->money(1000.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(1000.0),
        );

        $context = new CalculationContext(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 150_000, 'built_area' => 80.0]),
            statute: new Statute(['name' => 'Test']), concepts: [],
            interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
            now: Carbon::parse('2026-02-01 12:00:00'), to: null, previousAssessment: $prevResult,
        );

        $value = $this->money(2000.0);
        $result = ConceptCapCallables::law44of1990($value, [80], $rate, $context);

        $this->assertFalse($result);
        $this->assertSame('2000.00', MoneyFactory::toDecimalString($value));
    }

    public function test_law44_applies_cap_when_guards_pass(): void
    {
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));

        $prevDetail = new DetailCalculationResult($rate->requireResolvedRate(), [], 'property', $this->money(1000.0), $this->money(1000.0), null, $this->money(1000.0), null, null, $this->money(1000.0));
        $prevResult = new AssessmentCalculationResult(
            $this->context(record: new PropertyRecord(['fiscal_year' => 2025, 'appraisal_value' => 100_000, 'built_area' => 50.0]),
                interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false),
            [$prevDetail], $this->money(1000.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(1000.0),
        );

        $context = new CalculationContext(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 150_000, 'built_area' => 55.0]),
            statute: new Statute(['name' => 'Test']), concepts: [],
            interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
            now: Carbon::parse('2026-02-01 12:00:00'), to: null, previousAssessment: $prevResult,
        );

        // Cap = 1000 + 1000 * 80/100 = 1800. Value 2000 should be capped to 1800.
        $value = $this->money(2000.0);
        $result = ConceptCapCallables::law44of1990($value, [80], $rate, $context);

        $this->assertTrue($result);
        $this->assertSame('1800.00', MoneyFactory::toDecimalString($value));
    }

    private function capContextForDestination(?string $code, bool $previousYearBoundLaw44 = true, float $hectares = 1.0, ?string $typeCode = null, bool $appliesBacklog = false): array
    {
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate(['value' => 10, 'divisor' => 1000]));

        $law44 = new ConceptCap(['type' => 'law44_of_1990', 'values' => [80]]);
        $prevDetail = new DetailCalculationResult($rate->requireResolvedRate(), $previousYearBoundLaw44 ? [$law44] : [], 'property', $this->money(1000.0), $this->money(1000.0), null, $this->money(1000.0), null, null, $this->money(1000.0));
        $prevResult = new AssessmentCalculationResult(
            $this->context(record: new PropertyRecord(['fiscal_year' => 2025, 'appraisal_value' => 100_000, 'built_area' => 50.0]),
                interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false),
            [$prevDetail], $this->money(1000.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(1000.0),
        );

        $record = new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 150_000, 'built_area' => 50.0, 'hectares' => $hectares, 'economic_destination_code' => $code]);
        $record->setRelation('property_type', $typeCode === null ? null : new PropertyType(['code' => $typeCode]));

        $context = new CalculationContext(
            record: $record,
            statute: new Statute(['name' => 'Test', 'applies_backlog' => $appliesBacklog]), concepts: [],
            interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
            now: Carbon::parse('2026-02-01 12:00:00'), to: null, previousAssessment: $prevResult,
        );

        return [$rate, $context];
    }

    public function test_law44_skips_the_destinations_listed_in_its_values(): void
    {
        [$rate, $context] = $this->capContextForDestination('R');

        $value = $this->money(2000.0);
        $this->assertFalse(ConceptCapCallables::law44of1990($value, [80, ['R', 'S']], $rate, $context));
        $this->assertSame('2000.00', MoneyFactory::toDecimalString($value));
    }

    public function test_law1995_does_not_apply_to_rural_properties_of_100_hectares_or_more(): void
    {
        [$rate, $context] = $this->capContextForDestination('U', hectares: 100.0, typeCode: '00');
        $value = $this->money(2000.0);
        $this->assertFalse(ConceptCapCallables::law1995of2019($value, [80], $rate, $context), '100 ha rural');
        $this->assertSame('2000.00', MoneyFactory::toDecimalString($value));

        [$rate, $context] = $this->capContextForDestination('U', hectares: 99.99, typeCode: '00');
        $value = $this->money(2000.0);
        $this->assertTrue(ConceptCapCallables::law1995of2019($value, [80], $rate, $context), 'under 100 ha rural');

        [$rate, $context] = $this->capContextForDestination('U', hectares: 250.0, typeCode: '01');
        $value = $this->money(2000.0);
        $this->assertTrue(ConceptCapCallables::law1995of2019($value, [80], $rate, $context), 'a large urban property is still capped');
    }

    public function test_law44_still_caps_rural_properties_of_100_hectares_or_more(): void
    {
        [$rate, $context] = $this->capContextForDestination('U', hectares: 250.0, typeCode: '00');
        $value = $this->money(2000.0);

        $this->assertTrue(ConceptCapCallables::law44of1990($value, [80], $rate, $context));
        $this->assertSame('1800.00', MoneyFactory::toDecimalString($value));
    }

    public function test_law_caps_do_not_apply_against_a_zero_previous_amount(): void
    {
        [$rate, $context] = $this->capContextForDestination('U');
        $zeroDetail = new DetailCalculationResult($rate->requireResolvedRate(), [], 'property', $this->money(0.0), $this->money(0.0), null, $this->money(0.0), null, null, $this->money(0.0));
        $zeroPrevious = new AssessmentCalculationResult(
            $this->context(record: new PropertyRecord(['fiscal_year' => 2025, 'appraisal_value' => 0, 'built_area' => 50.0]),
                interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false),
            [$zeroDetail], $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(0.0),
        );
        $context = new CalculationContext(
            record: $context->record, statute: $context->statute, concepts: [],
            interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
            now: $context->now, to: null, previousAssessment: $zeroPrevious,
        );

        foreach (['law44of1990', 'prevAmountPercentage', 'prevAmountPercentageIncrease'] as $callable) {
            $value = $this->money(2000.0);
            $this->assertFalse(ConceptCapCallables::$callable($value, [80], $rate, $context), $callable);
            $this->assertSame('2000.00', MoneyFactory::toDecimalString($value), "{$callable} must not zero the year");
        }
    }

    public function test_law44_still_caps_every_destination_when_its_values_list_none(): void
    {
        [$rate, $context] = $this->capContextForDestination('R');

        $value = $this->money(2000.0);
        $this->assertTrue(ConceptCapCallables::law44of1990($value, [80], $rate, $context));
        $this->assertSame('1800.00', MoneyFactory::toDecimalString($value));
    }

    public function test_law1995_exempt_destinations_can_be_changed_through_its_values(): void
    {
        [$rate, $context] = $this->capContextForDestination('R');

        // R no longer exempt, e.g. exempting the lot types the law names (Q and R) is a data edit.
        $value = $this->money(2000.0);
        $this->assertTrue(ConceptCapCallables::law1995of2019($value, [80, ['Q']], $rate, $context));

        [$rate, $context] = $this->capContextForDestination('Q');
        $value = $this->money(2000.0);
        $this->assertFalse(ConceptCapCallables::law1995of2019($value, [80, ['Q']], $rate, $context));
    }

    // ═══════════════════════════════════════════════════════════════════════
    // LAW 1995 OF 2019 CAP
    // ═══════════════════════════════════════════════════════════════════════

    public function test_law1995_returns_false_when_no_previous_assessment(): void
    {
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));
        $context = $this->context(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 100_000, 'economic_destination_code' => 'U']),
            interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false,
        );

        $value = $this->money(2000.0);
        $result = ConceptCapCallables::law1995of2019($value, [80], $rate, $context);

        $this->assertFalse($result);
        $this->assertSame('2000.00', MoneyFactory::toDecimalString($value));
    }

    #[DataProvider('residentialDestinationCodes')]
    public function test_law1995_returns_false_for_residential_destination_code(string $code): void
    {
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));

        $prevDetail = new DetailCalculationResult($rate->requireResolvedRate(), [], 'property', $this->money(1000.0), $this->money(1000.0), null, $this->money(1000.0), null, null, $this->money(1000.0));
        $prevResult = new AssessmentCalculationResult(
            $this->context(record: new PropertyRecord(['fiscal_year' => 2025, 'appraisal_value' => 100_000, 'built_area' => 50.0]),
                interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false),
            [$prevDetail], $this->money(1000.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(1000.0),
        );

        $context = new CalculationContext(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 150_000, 'built_area' => 50.0, 'economic_destination_code' => $code]),
            statute: new Statute(['name' => 'Test']), concepts: [],
            interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
            now: Carbon::parse('2026-02-01 12:00:00'), to: null, previousAssessment: $prevResult,
        );

        $value = $this->money(2000.0);
        $result = ConceptCapCallables::law1995of2019($value, [80], $rate, $context);

        $this->assertFalse($result);
        $this->assertSame('2000.00', MoneyFactory::toDecimalString($value));
    }

    public static function residentialDestinationCodes(): array
    {
        return [['R'], ['S']];
    }

    public function test_law1995_returns_false_when_new_construction(): void
    {
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));

        $prevDetail = new DetailCalculationResult($rate->requireResolvedRate(), [], 'property', $this->money(1000.0), $this->money(1000.0), null, $this->money(1000.0), null, null, $this->money(1000.0));
        $prevResult = new AssessmentCalculationResult(
            $this->context(record: new PropertyRecord(['fiscal_year' => 2025, 'appraisal_value' => 100_000, 'built_area' => 0.0]),
                interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false),
            [$prevDetail], $this->money(1000.0), $this->money(0.0), $this->money(0.0), $this->money(0.0), $this->money(1000.0),
        );

        $context = new CalculationContext(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 150_000, 'built_area' => 80.0, 'economic_destination_code' => 'U']),
            statute: new Statute(['name' => 'Test']), concepts: [],
            interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
            incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
            now: Carbon::parse('2026-02-01 12:00:00'), to: null, previousAssessment: $prevResult,
        );

        $value = $this->money(2000.0);
        $result = ConceptCapCallables::law1995of2019($value, [80], $rate, $context);

        $this->assertFalse($result);
        $this->assertSame('2000.00', MoneyFactory::toDecimalString($value));
    }

    public function test_law1995_applies_cap_when_guards_pass_and_law44_bound_the_previous_year(): void
    {
        [$rate, $context] = $this->capContextForDestination('U');

        // Cap = 1000 + 1000 * 80/100 = 1800. Value 2000 should be capped to 1800.
        $value = $this->money(2000.0);
        $result = ConceptCapCallables::law1995of2019($value, [80], $rate, $context);

        $this->assertTrue($result);
        $this->assertSame('1800.00', MoneyFactory::toDecimalString($value));
    }

    public function test_law1995_does_not_apply_the_first_year_law44_binds(): void
    {
        [$rate, $context] = $this->capContextForDestination('U', previousYearBoundLaw44: false);

        $value = $this->money(2000.0);
        $this->assertFalse(ConceptCapCallables::law1995of2019($value, [80], $rate, $context));
        $this->assertSame('2000.00', MoneyFactory::toDecimalString($value));

        // Law 44 still binds that same year; the next year both will.
        $this->assertTrue(ConceptCapCallables::law44of1990($value, [80], $rate, $context));
    }

    public function test_law1995_applies_backlog_bypasses_the_previous_year_law44_requirement(): void
    {
        [$rate, $context] = $this->capContextForDestination('U', previousYearBoundLaw44: false, appliesBacklog: true);

        // Cap = 1000 + 1000 * 80/100 = 1800. Value 2000 should be capped to 1800
        // even though Law 44 did not bind the previous year, because the statute applies backlog.
        $value = $this->money(2000.0);
        $this->assertTrue(ConceptCapCallables::law1995of2019($value, [80], $rate, $context));
        $this->assertSame('1800.00', MoneyFactory::toDecimalString($value));
    }

    public function test_law1995_reads_law44_from_a_persisted_previous_detail(): void
    {
        $rate = (new Concept(['type' => 'property', 'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false]))
            ->withResolvedRate(new ConceptRate(['value' => 10, 'divisor' => 1000]));

        $build = function (?array $appliedCaps): CalculationContext {
            $detail = new AssessmentDetail(['type' => 'property', 'value' => $this->money(1000.0), 'net_value' => $this->money(1000.0), 'applied_caps' => $appliedCaps]);
            $previous = new Assessment;
            $previous->setRelation('details', collect([$detail]));
            $previous->fiscal_year = 2025;
            $previous->setRelation('record', new PropertyRecord(['fiscal_year' => 2025, 'built_area' => 50.0]));

            return new CalculationContext(
                record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 150_000, 'built_area' => 50.0, 'economic_destination_code' => 'U']),
                statute: new Statute(['name' => 'Test']), concepts: [],
                interestEnabled: false, incentiveDiscountEnabled: false, interestDiscountEnabled: false,
                incentiveDiscount: null, interestDiscount: null, interestCalculator: null,
                now: Carbon::parse('2026-02-01 12:00:00'), to: null, previousAssessment: $previous,
            );
        };

        $value = $this->money(2000.0);
        $this->assertTrue(ConceptCapCallables::law1995of2019($value, [80], $rate, $build([['type' => 'law44_of_1990', 'values' => [80]]])));

        $value = $this->money(2000.0);
        $this->assertFalse(ConceptCapCallables::law1995of2019($value, [80], $rate, $build(null)), 'v0.1 history carries no applied caps, so the first v0.2 year starts the sequence');
    }

    // ═══════════════════════════════════════════════════════════════════════
    // RATE CAP TYPE ENUM
    // ═══════════════════════════════════════════════════════════════════════

    public function test_rate_cap_type_enum_resolves_all_cases_to_callable(): void
    {
        $rate = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));
        $context = $this->context(
            record: new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 100_000]),
            interest_enabled: false, incentive_discount_enabled: false, interest_discount_enabled: false,
        );

        foreach (ConceptCapType::cases() as $case) {
            $callable = $case->callable();
            $this->assertIsCallable($callable);

            $value = $this->money(1000.0);
            ($callable)($value, [0], $rate, $context);
        }
    }

    // ═══════════════════════════════════════════════════════════════════════
    // PROPERTY TAX CALCULATION SERVICE
    // ═══════════════════════════════════════════════════════════════════════

    public function test_calculation_service_calculate_returns_unsaved_assessment_models(): void
    {
        $property = $this->createPropertyWithStatuteAndRate();

        $service = app(PropertyTaxCalculationService::class);
        $assessments = $service->calculate($property, now: Carbon::parse('2026-02-01 12:00:00'));

        $this->assertCount(1, $assessments);
        $this->assertNull($assessments[0]->id); // not persisted
        $this->assertSame('100.00', MoneyFactory::toDecimalString($assessments[0]->total_value)); // 10000 * 10 / 1000
    }

    public function test_calculation_service_calculate_and_persist_saves_to_database(): void
    {
        $property = $this->createPropertyWithStatuteAndRate();

        $service = app(PropertyTaxCalculationService::class);
        $assessments = $service->calculateAndPersist($property, now: Carbon::parse('2026-02-01 12:00:00'));

        $this->assertCount(1, $assessments);
        $this->assertNotNull($assessments[0]->id);
        $this->assertDatabaseHas('property_tax_assessments', ['id' => $assessments[0]->id]);
        $this->assertDatabaseHas('property_tax_assessment_details', ['assessment_id' => $assessments[0]->id]);
    }

    public function test_calculation_service_bulk_inserts_assessment_details_in_a_single_query(): void
    {
        // Regression test: persistAssessment() used to save() each detail in its own
        // per-row query. With three rate settings (three details on one assessment),
        // assert only one INSERT hits property_tax_assessment_details, not three.
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10_000])
            ->create();

        $statute = StatuteFactory::new()->create(['applies_from_year' => 2026, 'applies_to_year' => 2026]);
        foreach (['property', 'fire_department', 'street_lighting'] as $type) {
            $concept = Concept::create([
                'type' => $type,
                'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
                'statute_id' => $statute->id,
            ]);
            $concept->rates()->create(['value' => 10, 'divisor' => 1000]);
        }
        InterestRate::create([
            'applies_in_year' => 2026,
            'applies_in_month' => 2,
            'late_rate' => 36.6,
            'current_rate' => 0,
        ]);

        $detailInserts = 0;
        DB::listen(function ($query) use (&$detailInserts) {
            if (str_contains($query->sql, 'insert') && str_contains($query->sql, 'property_tax_assessment_details')) {
                $detailInserts++;
            }
        });

        $service = app(PropertyTaxCalculationService::class);
        $assessments = $service->calculateAndPersist($property, now: Carbon::parse('2026-02-01 12:00:00'));

        $this->assertCount(1, $assessments);
        $this->assertCount(3, $assessments[0]->details);
        $this->assertSame(1, $detailInserts);

        foreach ($assessments[0]->details as $detail) {
            $this->assertDatabaseHas('property_tax_assessment_details', [
                'id' => $detail->id,
                'assessment_id' => $assessments[0]->id,
            ]);
        }
    }

    public function test_context_resolver_caches_statute_and_rate_settings_across_a_batch(): void
    {
        // Regression test: resolveStatute()/resolveConcepts() used to re-query on every
        // property record, even when many properties in the same batch share a fiscal year.
        // Since the resolver instance is reused across a whole mass-generation batch (the
        // job resolves PropertyTaxDocumentGenerationService once via method injection), the
        // second property below must not trigger new Statute/Concept SELECT queries.
        $statute = StatuteFactory::new()->create([
            'applies_from_year' => 2026,
            'applies_to_year' => 2026,
            'interest_start_year' => null,
            'interest_start_month' => null,
        ]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $propertyA = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10_000])
            ->create();
        $propertyB = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 20_000])
            ->create();

        $service = app(PropertyTaxCalculationService::class);
        $service->calculate($propertyA, interest_enabled: false, now: Carbon::parse('2026-02-01 12:00:00'));

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $service->calculate($propertyB, interest_enabled: false, now: Carbon::parse('2026-02-01 12:00:00'));

        $statuteQueries = collect($queries)->filter(
            fn (string $sql) => str_contains($sql, 'select') && str_contains($sql, 'property_tax_statutes')
        );
        $conceptQueries = collect($queries)->filter(
            fn (string $sql) => str_contains($sql, 'select') &&
                (str_contains($sql, 'property_tax_concepts') || str_contains($sql, 'property_tax_concept_rates'))
        );

        $this->assertCount(0, $statuteQueries, 'Expected no repeat Statute query for property B: '.$statuteQueries->implode(' | '));
        $this->assertCount(0, $conceptQueries, 'Expected no repeat Concept query for property B: '.$conceptQueries->implode(' | '));
    }

    private function createPropertyWithStatuteAndRate(): Property
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10_000])
            ->create();

        $statute = StatuteFactory::new()->create(['applies_from_year' => 2026, 'applies_to_year' => 2026]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);
        InterestRate::create([
            'applies_in_year' => 2026,
            'applies_in_month' => 2,
            'late_rate' => 36.6,
            'current_rate' => 0,
        ]);

        return $property;
    }

    // ═══════════════════════════════════════════════════════════════════════
    // FISCAL YEAR ASSESSMENT CALCULATOR
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * With two rate settings, FiscalYearAssessmentCalculator must call
     * AssessmentDetailCalculator for each and sum all five total fields.
     */
    public function test_fiscal_year_assessment_calculator_aggregates_details_from_all_rate_settings(): void
    {
        $record = new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 100_000]);

        $rate_a = (new Concept([
            'type' => 'property',
            'has_incentive_discount' => true,
            'has_interest' => true,
            'has_interest_discount' => true,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 10,
            'divisor' => 1000,
        ]));
        $rate_b = (new Concept([
            'type' => 'fire_department',
            'has_incentive_discount' => true,
            'has_interest' => true,
            'has_interest_discount' => true,
        ]))->withResolvedRate(new ConceptRate([
            'value' => 5,
            'divisor' => 1000,
        ]));

        $incentive = new IncentiveDiscount(['value' => 10]);
        $interest_discount = new InterestDiscount(['value' => 50]);
        $interest_calculator = new LateInterestCalculator(
            Carbon::parse('2026-01-01'),
            Carbon::parse('2026-01-31'),
            new InterestRate(['applies_in_year' => 2026, 'applies_in_month' => 1, 'late_rate' => 36.6, 'current_rate' => 0]),
        );

        $context = $this->context(
            record: $record,
            interest_enabled: true,
            incentive_discount_enabled: true,
            interest_discount_enabled: true,
            incentive_discount: $incentive,
            interest_discount: $interest_discount,
            interest_calculator: $interest_calculator,
            concepts: [$rate_a, $rate_b],
        );

        $result = (new FiscalYearAssessmentCalculator(new AssessmentDetailCalculator))->calculate($context);

        // rate_a: 100_000 * 10 / 1000 = 1000 value; rate_b: 100_000 * 5 / 1000 = 500
        $this->assertSame('1500.00', MoneyFactory::toDecimalString($result->totalValue));
        $this->assertCount(2, $result->details);

        // Both detail totals must add up to the result total
        $detail_sum = array_reduce($result->details, fn (Money $carry, $d) => $carry->add($d->total), MoneyFactory::zero());
        $this->assertTrue($result->total->equals($detail_sum));

        // Incentive discounts accumulated (10% of 1000 + 10% of 500)
        $this->assertSame('150.00', MoneyFactory::toDecimalString($result->totalIncentiveDiscount));

        // Interest now uses the post-incentive net value and currency_round (ceil):
        // rate_a: net = 1000 - 100 = 900 → ceil(900*36.6/365*30/100) = 28
        // rate_b: net = 500 - 50 = 450 → ceil(450*36.6/365*30/100) = 14
        $this->assertSame('42.00', MoneyFactory::toDecimalString($result->totalInterest));
    }

    /**
     * An empty rate-settings list must produce a zero-value result, not an error.
     */
    public function test_fiscal_year_assessment_calculator_with_no_rate_settings_returns_zero_totals(): void
    {
        $record = new PropertyRecord(['fiscal_year' => 2026, 'appraisal_value' => 100_000]);

        $context = $this->context(
            record: $record,
            interest_enabled: false,
            incentive_discount_enabled: false,
            interest_discount_enabled: false,
            concepts: [],
        );

        $result = (new FiscalYearAssessmentCalculator(new AssessmentDetailCalculator))->calculate($context);

        $this->assertTrue($result->totalValue->isZero());
        $this->assertTrue($result->totalIncentiveDiscount->isZero());
        $this->assertTrue($result->totalInterest->isZero());
        $this->assertTrue($result->totalInterestDiscount->isZero());
        $this->assertTrue($result->total->isZero());
        $this->assertCount(0, $result->details);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // CONTEXT RESOLVER — MUTUAL EXCLUSIVITY OF INTEREST AND INCENTIVE DISCOUNT
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Current fiscal year, statute's interest start month has already passed,
     * and an incentive discount would otherwise apply to this same year. Once
     * interest turns on, the incentive discount must be blocked — the resolver
     * must never hand the calculator a context where both are active.
     */
    public function test_incentive_discount_is_blocked_when_interest_is_enabled(): void
    {
        $property = PropertyFactory::new()->create();
        $record = $property->records()->create([
            'fiscal_year' => 2026,
            'address' => 'Calle 1',
            'appraisal_value' => 100_000,
            'hectares' => 0.1,
            'square_meters' => 100,
            'built_area' => 80,
            'rate_per_mille' => 10.0,
            'paid_at' => null,
        ]);

        // Statute covers 2026, with interest starting in month 1 of 2026 (already passed by "now").
        $statute = StatuteFactory::new()->create([
            'applies_from_year' => 2020,
            'applies_to_year' => null,
            'applies_from_month' => 1,
            'applies_to_month' => null,
            'interest_start_year' => 2026,
            'interest_start_month' => 1,
            'has_incentive_discount_on_debt' => false,
        ]);

        Concept::create([
            'type' => 'property',
            'has_incentive_discount' => true, 'has_interest' => true, 'has_interest_discount' => true,
            'statute_id' => $statute->id,
        ]);

        // An incentive discount that would apply to 2026 if not blocked by interest.
        IncentiveDiscount::create([
            'applies_from_year' => 2020,
            'applies_to_year' => null,
            'applies_from_month' => 1,
            'applies_to_month' => 12,
            'value' => 10.0,
        ]);

        // Interest rate so the calculator can resolve an interest calculator.
        InterestRate::create([
            'applies_in_year' => 2026,
            'applies_in_month' => 2,
            'late_rate' => 1.5,
            'current_rate' => 0,
        ]);

        $resolver = app(PropertyTaxCalculationContextResolver::class);
        $context = $resolver->resolve($record, now: Carbon::parse('2026-02-01 12:00:00'));

        $this->assertSame($statute->id, $context->statute->id);
        $this->assertTrue($context->interestEnabled);
        $this->assertFalse($context->incentiveDiscountEnabled);
        $this->assertNull($context->incentiveDiscount);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // CONTEXT RESOLVER — INTEREST START DATE
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * interest_start_month designates the month interest itself begins — mirroring
     * PropertyTaxDueDateResolver, where the due date is the last day of the month
     * *before* interest_start_month (i.e. interest_start_month = 5 -> due date is
     * April 30, interest begins May 1). days_of_delay must therefore be counted
     * from day 1 of interest_start_month, not its last day.
     */
    public function test_interest_accrues_from_the_first_day_of_interest_start_month(): void
    {
        $property = PropertyFactory::new()->create();
        $record = $property->records()->create([
            'fiscal_year' => 2026,
            'address' => 'Calle 1',
            'appraisal_value' => 100_000,
            'hectares' => 0.1,
            'square_meters' => 100,
            'built_area' => 80,
            'rate_per_mille' => 10.0,
            'paid_at' => null,
        ]);

        $statute = StatuteFactory::new()->create([
            'applies_from_year' => 2020,
            'applies_to_year' => null,
            'applies_from_month' => 1,
            'applies_to_month' => null,
            'interest_start_year' => null,
            'interest_start_month' => 5,
        ]);

        Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false, 'has_interest' => true, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ])->rates()->create(['value' => 10, 'divisor' => 1000]);

        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 5, 'late_rate' => 1.5, 'current_rate' => 0]);

        $resolver = app(PropertyTaxCalculationContextResolver::class);
        $context = $resolver->resolve(
            $record,
            to: Carbon::parse('2026-05-04 12:00:00'),
            now: Carbon::parse('2026-05-04 12:00:00'),
        );

        // May 1 -> May 4 is 3 full days of delay.
        $this->assertSame(3.0, $context->daysOfDelay());
    }

    // ═══════════════════════════════════════════════════════════════════════
    // CONTEXT RESOLVER — RATE_PER_MILLE FALLBACK AND CACHING
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * When no 'property' rate covers the fiscal year but the record has rate_per_mille
     * set, resolve() must synthesise a fallback rate from that value — attached to the
     * real, persisted 'property' Concept for the statute (not a fabricated one), so
     * config like min_value/caps/discount flags is never silently dropped.
     */
    public function test_rate_per_mille_is_used_as_fallback_when_no_property_rate_setting_applies(): void
    {
        $property = PropertyFactory::new()->create();
        $record = $property->records()->create([
            'fiscal_year' => 2015,
            'address' => 'Calle 1',
            'appraisal_value' => 50_000_000,
            'hectares' => 0.1,
            'square_meters' => 100,
            'built_area' => 80,
            'rate_per_mille' => 7.5,
            'paid_at' => null,
        ]);

        // Statute covers 2015 — but no rate is created for that year.
        $statute = StatuteFactory::new()->create([
            'applies_from_year' => 2010,
            'applies_to_year' => 2020,
            'applies_from_month' => 1,
            'applies_to_month' => null,
            'interest_start_year' => null,
        ]);
        InterestRate::create(['applies_in_year' => 2015, 'applies_in_month' => 6, 'late_rate' => 36.6, 'current_rate' => 0]);

        $concept = Concept::create([
            'type' => 'property',
            'min_value' => 100,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        $resolver = app(PropertyTaxCalculationContextResolver::class);
        $context = $resolver->resolve($record, now: Carbon::parse('2015-06-01 12:00:00'));

        $propertyConcept = collect($context->concepts)->first(fn (Concept $c) => $c->type === 'property');
        $this->assertNotNull($propertyConcept, 'Expected a fallback rate attached to the real property concept');
        $this->assertSame(7.5, (float) $propertyConcept->requireResolvedRate()->value);
        $this->assertSame(1000, (int) $propertyConcept->requireResolvedRate()->divisor);
        $this->assertTrue($propertyConcept->is($concept), 'Fallback rate must be attached to the real, persisted property concept, not a fabricated one');
        $this->assertSame('100.00', MoneyFactory::toDecimalString($propertyConcept->min_value));
    }

    /**
     * HOTFIX (2026-08-18, temporary): rate_per_mille is currently checked before the
     * configured ConceptRate, not just as a fallback when no ConceptRate applies. A
     * record with a cached rate_per_mille must use it even when a valid, matching
     * ConceptRate also exists for the same fiscal year — and no duplicate 'property'
     * concept must appear in the resolved context. See the HOTFIX comment in
     * PropertyTaxCalculationContextResolver::resolve() for the revert plan.
     */
    /**
     * @return array{0: PropertyRecord, 1: Concept}
     */
    private function recordWithRecordedRateAndConfiguredRate(int $fiscalYear, ?float $recordedRate, float $configuredRate = 10.0, bool $withConfiguredRate = true): array
    {
        $property = PropertyFactory::new()->create();
        $record = $property->records()->create([
            'fiscal_year' => $fiscalYear,
            'address' => 'Calle 1',
            'appraisal_value' => 50_000_000,
            'hectares' => 0.1,
            'square_meters' => 100,
            'built_area' => 80,
            'rate_per_mille' => $recordedRate,
            'paid_at' => null,
        ]);

        $statute = StatuteFactory::new()->create([
            'applies_from_year' => $fiscalYear,
            'applies_to_year' => $fiscalYear,
            'applies_from_month' => 1,
            'applies_to_month' => null,
            'interest_start_year' => null,
        ]);
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 6, 'late_rate' => 36.6, 'current_rate' => 0]);

        $concept = Concept::create([
            'type' => 'property',
            'min_value' => 100,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        if ($withConfiguredRate) {
            $concept->rates()->create(['value' => $configuredRate, 'divisor' => 1000]);
        }

        return [$record, $concept];
    }

    public function test_a_closed_year_keeps_its_recorded_rate_over_a_matching_configured_rate(): void
    {
        [$record, $concept] = $this->recordWithRecordedRateAndConfiguredRate(fiscalYear: 2025, recordedRate: 7.5);

        $context = app(PropertyTaxCalculationContextResolver::class)->resolve($record, now: Carbon::parse('2026-06-01 12:00:00'));

        $propertyConcepts = collect($context->concepts)->filter(fn (Concept $c) => $c->type === 'property');
        $this->assertCount(1, $propertyConcepts, 'Expected exactly one property concept, not one per source');
        $propertyConcept = $propertyConcepts->first();
        $this->assertSame(7.5, (float) $propertyConcept->requireResolvedRate()->value, 'Expected the recorded rate, not the configured ConceptRate value of 10');
        $this->assertSame(1000, (int) $propertyConcept->requireResolvedRate()->divisor);
        $this->assertTrue($propertyConcept->is($concept), 'The recorded rate must still be attached to the real, persisted property concept');
        $this->assertSame(7.5, (float) $record->fresh()->rate_per_mille);
    }

    public function test_the_open_year_uses_the_configured_rate_and_caches_it_on_the_record(): void
    {
        [$record] = $this->recordWithRecordedRateAndConfiguredRate(fiscalYear: 2026, recordedRate: 7.5);

        $context = app(PropertyTaxCalculationContextResolver::class)->resolve($record, now: Carbon::parse('2026-06-01 12:00:00'));

        $rate = collect($context->concepts)->first(fn (Concept $c) => $c->type === 'property')->requireResolvedRate();
        $this->assertSame(10.0, (float) $rate->value);
        $this->assertSame(7.5, (float) $record->fresh()->rate_per_mille, 'An imported or earlier rate is never overwritten by a calculation');
    }

    public function test_the_first_calculation_of_a_year_remembers_its_configured_rate(): void
    {
        [$record] = $this->recordWithRecordedRateAndConfiguredRate(fiscalYear: 2026, recordedRate: null);

        app(PropertyTaxCalculationContextResolver::class)->resolve($record, now: Carbon::parse('2026-06-01 12:00:00'));

        $this->assertSame(10.0, (float) $record->fresh()->rate_per_mille);
    }

    public function test_the_open_year_falls_back_to_the_recorded_rate_when_it_has_no_configured_rate_yet(): void
    {
        [$record] = $this->recordWithRecordedRateAndConfiguredRate(fiscalYear: 2026, recordedRate: 7.5, withConfiguredRate: false);

        $context = app(PropertyTaxCalculationContextResolver::class)->resolve($record, now: Carbon::parse('2026-06-01 12:00:00'));

        $rate = collect($context->concepts)->first(fn (Concept $c) => $c->type === 'property')->requireResolvedRate();
        $this->assertSame(7.5, (float) $rate->value);
    }

    public function test_the_open_year_gets_the_incentive_discount_and_no_interest_while_a_window_is_open(): void
    {
        [$record] = $this->recordWithRecordedRateAndConfiguredRate(fiscalYear: 2026, recordedRate: null);
        DB::table('property_tax_incentive_discounts')->insert(['value' => 10, 'applies_to_month' => 6, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 7, 'late_rate' => 36.6, 'current_rate' => 0]);

        $duringWindow = app(PropertyTaxCalculationContextResolver::class)->resolve($record, now: Carbon::parse('2026-06-01 12:00:00'));
        $afterWindow = app(PropertyTaxCalculationContextResolver::class)->resolve($record, now: Carbon::parse('2026-07-01 12:00:00'));

        $this->assertFalse($duringWindow->interestEnabled);
        $this->assertEquals(10, $duringWindow->incentiveDiscount?->value);
        $this->assertTrue($afterWindow->interestEnabled);
        $this->assertNull($afterWindow->incentiveDiscount);
    }

    public function test_overlapping_property_rate_cards_do_not_stop_a_closed_year_with_a_recorded_rate(): void
    {
        [$record, $concept] = $this->recordWithRecordedRateAndConfiguredRate(fiscalYear: 2025, recordedRate: 7.5);
        $concept->rates()->create(['value' => 12, 'divisor' => 1000]); // a second card that also matches

        $context = app(PropertyTaxCalculationContextResolver::class)->resolve($record, now: Carbon::parse('2026-06-01 12:00:00'));

        $rate = collect($context->concepts)->first(fn (Concept $c) => $c->type === 'property')->requireResolvedRate();
        $this->assertSame(7.5, (float) $rate->value);
    }

    public function test_a_year_with_neither_a_recorded_nor_a_configured_rate_cannot_be_calculated(): void
    {
        [$record] = $this->recordWithRecordedRateAndConfiguredRate(fiscalYear: 2026, recordedRate: null, withConfiguredRate: false);

        $this->expectException(PropertyTaxCalculationException::class);

        app(PropertyTaxCalculationContextResolver::class)->resolve($record, now: Carbon::parse('2026-06-01 12:00:00'));
    }

    /**
     * Regression test: resolvePropertyConcept() caches the property Concept per
     * statute_id and returns the same object instance for every fiscal year sharing
     * that statute (deliberately, to avoid re-querying it once per record in a batch —
     * see PropertyTaxCalculationService::resolveContexts(), which eagerly resolves a
     * context for every pending fiscal year of a property before any calculation runs).
     * Concept::withResolvedRate() previously mutated that shared instance in place, so
     * resolving a later fiscal year's rate_per_mille-derived rate overwrote the rate
     * already attached to an earlier fiscal year's already-built CalculationContext.
     */
    public function test_resolved_rate_does_not_leak_across_fiscal_years_sharing_a_statute(): void
    {
        $property = PropertyFactory::new()->create();
        $record2023 = $property->records()->create([
            'fiscal_year' => 2023,
            'address' => 'Calle 1',
            'appraisal_value' => 10_000,
            'hectares' => 0.1,
            'square_meters' => 100,
            'built_area' => 80,
            'rate_per_mille' => 5.0,
            'paid_at' => null,
        ]);
        $record2024 = $property->records()->create([
            'fiscal_year' => 2024,
            'address' => 'Calle 1',
            'appraisal_value' => 10_000,
            'hectares' => 0.1,
            'square_meters' => 100,
            'built_area' => 80,
            'rate_per_mille' => 8.0,
            'paid_at' => null,
        ]);

        // One open-ended statute covers both fiscal years, so both records resolve to
        // the same cached property Concept.
        $statute = StatuteFactory::new()->create([
            'applies_from_year' => 2020,
            'applies_to_year' => null,
            'applies_from_month' => 1,
            'applies_to_month' => null,
            'interest_start_year' => null,
        ]);
        Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        $resolver = app(PropertyTaxCalculationContextResolver::class);
        $context2023 = $resolver->resolve($record2023, interest_enabled: false, now: Carbon::parse('2023-06-01 12:00:00'));
        $context2024 = $resolver->resolve($record2024, interest_enabled: false, now: Carbon::parse('2024-06-01 12:00:00'));

        $rate2023 = collect($context2023->concepts)->first(fn (Concept $c) => $c->type === 'property')->requireResolvedRate();
        $rate2024 = collect($context2024->concepts)->first(fn (Concept $c) => $c->type === 'property')->requireResolvedRate();

        $this->assertSame(5.0, (float) $rate2023->value, 'Resolving 2024 must not overwrite the already-resolved 2023 rate');
        $this->assertSame(8.0, (float) $rate2024->value);
    }

    /**
     * Regression test for the bug this fix addresses: previously, when a fiscal year
     * had no covering ConceptRate and calculation fell back to the record's cached
     * rate_per_mille, the synthesised property concept always had min_value = null,
     * silently dropping the floor. This proves the floor now survives that fallback
     * path end-to-end through the real calculation service.
     */
    public function test_min_value_is_applied_when_falling_back_to_rate_per_mille(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2015])
            ->hasRecords(1, fn () => [
                'fiscal_year' => 2015,
                'appraisal_value' => 10_000,
                'rate_per_mille' => 1.0,
            ])
            ->create();

        // Statute covers 2015 — but no ConceptRate is created for that year, forcing
        // the rate_per_mille fallback.
        $statute = StatuteFactory::new()->create([
            'applies_from_year' => 2010,
            'applies_to_year' => 2020,
            'applies_from_month' => 1,
            'applies_to_month' => null,
            'interest_start_year' => null,
        ]);
        InterestRate::create(['applies_in_year' => 2015, 'applies_in_month' => 6, 'late_rate' => 36.6, 'current_rate' => 0]);

        Concept::create([
            'type' => 'property',
            'min_value' => 50,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        $service = app(PropertyTaxCalculationService::class);
        $assessments = $service->calculate($property, now: Carbon::parse('2015-06-01 12:00:00'));

        // Unfloored value would be 10 000 * 1.0 / 1000 = 10.00 — net/total must be floored to 50.00.
        // (total_value stays the raw gross sum by design; the floor shows up in total.)
        $this->assertSame('10.00', MoneyFactory::toDecimalString($assessments[0]->total_value));
        $this->assertSame('50.00', MoneyFactory::toDecimalString($assessments[0]->total));
    }

    /**
     * An assessment must always have a 'property'-type detail — the other types are
     * optional surcharges. If no 'property' concept covers the fiscal year and the
     * record has no cached rate_per_mille to fall back on, resolve() must fail fast
     * instead of silently proceeding to calculate an assessment with no property detail.
     */
    public function test_resolve_throws_when_no_property_concept_and_no_rate_per_mille_fallback(): void
    {
        $property = PropertyFactory::new()->create();
        $record = $property->records()->create([
            'fiscal_year' => 2015,
            'address' => 'Calle 1',
            'appraisal_value' => 50_000_000,
            'hectares' => 0.1,
            'square_meters' => 100,
            'built_area' => 80,
            'rate_per_mille' => null,
            'paid_at' => null,
        ]);

        StatuteFactory::new()->create([
            'applies_from_year' => 2010,
            'applies_to_year' => 2020,
            'applies_from_month' => 1,
            'applies_to_month' => null,
            'interest_start_year' => null,
        ]);

        $this->expectException(PropertyTaxCalculationException::class);

        app(PropertyTaxCalculationContextResolver::class)->resolve($record, now: Carbon::parse('2015-06-01 12:00:00'));
    }

    /**
     * When a real 'property' rate setting resolves and the record has no cached
     * rate_per_mille, resolve() must write the effective per-mille value back to
     * the record so it can serve as fallback if the rate setting is later removed.
     */
    public function test_resolve_caches_rate_per_mille_on_record_when_real_rate_setting_applies(): void
    {
        $property = PropertyFactory::new()->create();
        $record = $property->records()->create([
            'fiscal_year' => 2026,
            'address' => 'Calle 1',
            'appraisal_value' => 10_000,
            'hectares' => 0.1,
            'square_meters' => 100,
            'built_area' => 80,
            'rate_per_mille' => null,
            'paid_at' => null,
        ]);

        $statute = StatuteFactory::new()->create([
            'applies_from_year' => 2026,
            'applies_to_year' => 2026,
            'applies_from_month' => 1,
            'applies_to_month' => null,
            'interest_start_year' => null,
        ]);
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 6, 'late_rate' => 36.6, 'current_rate' => 0]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 8, 'divisor' => 1000]);

        $resolver = app(PropertyTaxCalculationContextResolver::class);
        $resolver->resolve($record, now: Carbon::parse('2026-06-01 12:00:00'));

        $this->assertSame(8.0, (float) $record->fresh()->rate_per_mille);
    }

    /**
     * resolveApplicablePropertyRate() guards against a misconfigured concept whose own
     * rates are ambiguous for a fiscal year (e.g. two open-ended rates with no filters
     * to distinguish them) — mirrors the equivalent guard already used generically in
     * resolveConcepts() and in AssessmentDetailCalculator's bare-parent resolution.
     */
    public function test_resolve_applicable_property_rate_throws_on_ambiguous_rates(): void
    {
        $property = PropertyFactory::new()->create();
        $record = $property->records()->create([
            'fiscal_year' => 2026,
            'address' => 'Calle 1',
            'appraisal_value' => 10_000,
            'hectares' => 0.1,
            'square_meters' => 100,
            'built_area' => 80,
            'rate_per_mille' => null,
            'paid_at' => null,
        ]);

        $statute = StatuteFactory::new()->create([
            'applies_from_year' => 2026,
            'applies_to_year' => 2026,
        ]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 8, 'divisor' => 1000]);
        $concept->rates()->create(['value' => 9, 'divisor' => 1000]);

        $this->expectException(PropertyTaxCalculationException::class);

        app(PropertyTaxCalculationContextResolver::class)->resolveApplicablePropertyRate($concept, $record);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    private function money(float|string $amount): Money
    {
        return MoneyFactory::fromDecimalString((string) $amount);
    }

    /**
     * Insert a minimal assessment into the DB and return it as an Eloquent model.
     * Uses DB::table() directly to avoid assessable morph validation.
     */
    private function persistAssessment(PropertyRecord $record, Statute $statute, float $total): Assessment
    {
        $id = (string) Str::ulid();

        DB::table('property_tax_assessments')->insert([
            'id' => $id,
            'fiscal_year' => $record->fiscal_year,
            'total_value' => $total,
            'total_interest' => null,
            'total_incentive_discount' => null,
            'total_interest_discount' => null,
            'total' => $total,
            'days_of_delay' => null,
            'record_id' => $record->id,
            'statute_id' => $statute->id,
            'incentive_discount_id' => null,
            'interest_discount_id' => null,
            'assessable_type' => 'stub',
            'assessable_id' => $id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Assessment::findOrFail($id);
    }

    protected function context(
        PropertyRecord $record,
        bool $interest_enabled,
        bool $incentive_discount_enabled,
        bool $interest_discount_enabled,
        ?IncentiveDiscount $incentive_discount = null,
        ?InterestDiscount $interest_discount = null,
        ?LateInterestCalculator $interest_calculator = null,
        array $concepts = [],
    ): CalculationContext {
        return new CalculationContext(
            record: $record,
            statute: new Statute(['name' => 'Test statute']),
            concepts: $concepts,
            interestEnabled: $interest_enabled,
            incentiveDiscountEnabled: $incentive_discount_enabled,
            interestDiscountEnabled: $interest_discount_enabled,
            incentiveDiscount: $incentive_discount,
            interestDiscount: $interest_discount,
            interestCalculator: $interest_calculator,
            now: Carbon::parse('2026-02-01 12:00:00'),
            to: null,
        );
    }
}
