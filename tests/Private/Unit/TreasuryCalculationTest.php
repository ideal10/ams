<?php

namespace Tests\Private\Unit;

use App\Private\Calculators\Treasury\PropertyTax\AssessmentDetailCalculator;
use App\Private\Calculators\Treasury\PropertyTax\CalculationContext;
use App\Private\Calculators\Treasury\PropertyTax\LateInterestCalculator;
use App\Private\Calculators\Treasury\PropertyTax\PropertyTaxCalculator;
use App\Private\Models\Treasury\InterestRate;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Private\Models\Treasury\PropertyTax\InterestDiscount;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Illuminate\Support\Carbon;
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
        $this->assertSame(30.0, $calculator->calculate(1000));
    }

    public function test_assessment_detail_calculator_calculates_base_rate_without_optional_adjustments(): void
    {
        $record = new PropertyRecord([
            'fiscal_year' => 2026,
            'appraisal_value' => 200000,
        ]);

        $rate = new RateSetting([
            'type' => 'property',
            'value' => 10,
            'divisor' => 1000,
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]);

        $calculator = new AssessmentDetailCalculator;

        $detail = $calculator->calculate($rate, $this->context(
            record: $record,
            interest_enabled: false,
            incentive_discount_enabled: false,
            interest_discount_enabled: false,
        ))->toModel(new Assessment);

        $this->assertSame('property', $detail->type);
        $this->assertSame(2000.0, $detail->value);
        $this->assertSame(2000.0, $detail->total);
        $this->assertNull($detail->interest);
        $this->assertNull($detail->incentive_discount);
        $this->assertNull($detail->interest_discount);
        $this->assertTrue($detail->relationLoaded('rate'));
        $this->assertTrue($detail->relationLoaded('assessment'));
    }

    public function test_assessment_detail_calculator_applies_incentive_interest_and_interest_discount(): void
    {
        $record = new PropertyRecord([
            'fiscal_year' => 2026,
            'appraisal_value' => 100000,
        ]);

        $rate = new RateSetting([
            'type' => 'property',
            'value' => 10,
            'divisor' => 1000,
            'has_incentive_discount' => true,
            'has_interest' => true,
            'has_interest_discount' => true,
        ]);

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

        $this->assertSame(1000.0, $detail->value);
        $this->assertSame(100.0, $detail->incentive_discount);
        $this->assertSame(30.0, $detail->interest);
        $this->assertSame(15.0, $detail->interest_discount);
        $this->assertSame(915.0, $detail->total);
    }

    public function test_assessment_detail_calculator_applies_minimum_to_discounted_value(): void
    {
        $record = new PropertyRecord([
            'fiscal_year' => 2026,
            'appraisal_value' => 100000,
        ]);

        $rate = new RateSetting([
            'type' => 'property',
            'value' => 1,
            'divisor' => 1000,
            'min_value' => 90,
            'has_incentive_discount' => true,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]);

        $detail = (new AssessmentDetailCalculator)->calculate($rate, $this->context(
            record: $record,
            interest_enabled: false,
            incentive_discount_enabled: true,
            interest_discount_enabled: false,
            incentive_discount: new IncentiveDiscount(['value' => 20]),
        ))->toModel(new Assessment);

        $this->assertSame(20.0, $detail->incentive_discount);
        $this->assertSame(110.0, $detail->value);
        $this->assertSame(90.0, $detail->total);
    }

    public function test_assessment_detail_calculator_does_not_apply_interest_discount_when_interest_is_disabled(): void
    {
        $record = new PropertyRecord([
            'fiscal_year' => 2026,
            'appraisal_value' => 100000,
        ]);

        $rate = new RateSetting([
            'type' => 'property',
            'value' => 10,
            'divisor' => 1000,
            'has_incentive_discount' => false,
            'has_interest' => true,
            'has_interest_discount' => true,
        ]);

        $detail = (new AssessmentDetailCalculator)->calculate($rate, $this->context(
            record: $record,
            interest_enabled: false,
            incentive_discount_enabled: false,
            interest_discount_enabled: true,
            interest_discount: new InterestDiscount(['value' => 50]),
        ))->toModel(new Assessment);

        $this->assertSame(1000.0, $detail->value);
        $this->assertNull($detail->interest);
        $this->assertNull($detail->interest_discount);
        $this->assertSame(1000.0, $detail->total);
    }

    public function test_property_tax_calculator_calculates_contexts_without_shared_state(): void
    {
        $first_record = new PropertyRecord([
            'fiscal_year' => 2026,
            'appraisal_value' => 100000,
        ]);
        $second_record = new PropertyRecord([
            'fiscal_year' => 2025,
            'appraisal_value' => 200000,
        ]);
        $rate = new RateSetting([
            'type' => 'property',
            'value' => 10,
            'divisor' => 1000,
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]);

        $first_context = $this->context(
            record: $first_record,
            interest_enabled: false,
            incentive_discount_enabled: false,
            interest_discount_enabled: false,
            rate_settings: [$rate],
        );
        $second_context = $this->context(
            record: $second_record,
            interest_enabled: false,
            incentive_discount_enabled: false,
            interest_discount_enabled: false,
            rate_settings: [$rate],
        );

        $results = (new PropertyTaxCalculator)->calculate([$first_context, $second_context]);

        $this->assertCount(2, $results);
        $this->assertSame(1000.0, $results[0]->total);
        $this->assertSame(2000.0, $results[1]->total);
    }

    protected function context(
        PropertyRecord $record,
        bool $interest_enabled,
        bool $incentive_discount_enabled,
        bool $interest_discount_enabled,
        ?IncentiveDiscount $incentive_discount = null,
        ?InterestDiscount $interest_discount = null,
        ?LateInterestCalculator $interest_calculator = null,
        array $rate_settings = [],
    ): CalculationContext {
        return new CalculationContext(
            record: $record,
            statute: new Statute(['name' => 'Test statute']),
            rateSettings: $rate_settings,
            interestEnabled: $interest_enabled,
            incentiveDiscountEnabled: $incentive_discount_enabled,
            interestDiscountEnabled: $interest_discount_enabled,
            incentiveDiscount: $incentive_discount,
            interestDiscount: $interest_discount,
            interestCalculator: $interest_calculator,
            now: Carbon::parse('2026-02-01'),
            to: null,
        );
    }
}
