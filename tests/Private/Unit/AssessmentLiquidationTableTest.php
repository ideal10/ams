<?php

namespace Tests\Private\Unit;

use App\Private\Enums\Treasury\PropertyTax\RateSettingType;
use App\Private\Helpers\Treasury\AssessmentLiquidationTable;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Support\Money\MoneyFactory;
use Tests\TestCase;

class AssessmentLiquidationTableTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<array<string, mixed>>  $details
     */
    protected function makeAssessment(array $attributes, array $details): Assessment
    {
        $assessment = (new Assessment)->forceFill($attributes);

        $assessment->setRelation('details', collect(array_map(
            fn (array $detail) => new AssessmentDetail($detail),
            $details,
        )));

        return $assessment;
    }

    public function test_net_amount_prefers_net_value_and_falls_back_to_value_minus_incentive_discount(): void
    {
        $withNetValue = new AssessmentDetail(['value' => 100, 'incentive_discount' => 10, 'net_value' => 85]);
        $withoutNetValue = new AssessmentDetail(['value' => 100, 'incentive_discount' => 10]);
        $withoutDiscount = new AssessmentDetail(['value' => 100]);

        $this->assertSame('85.00', MoneyFactory::toDecimalString($withNetValue->net_amount));
        $this->assertSame('90.00', MoneyFactory::toDecimalString($withoutNetValue->net_amount));
        $this->assertSame('100.00', MoneyFactory::toDecimalString($withoutDiscount->net_amount));
    }

    public function test_detail_accessors_resolve_by_rate_setting_type(): void
    {
        $assessment = $this->makeAssessment(['fiscal_year' => 2026, 'total' => 130], [
            ['type' => RateSettingType::PROPERTY->value, 'value' => 100],
            ['type' => RateSettingType::FIRE_DEPARTMENT->value, 'value' => 20, 'interest' => 3],
            ['type' => RateSettingType::ENVIRONMENTAL->value, 'value' => 10, 'interest' => 2],
        ]);

        $this->assertSame('100.00', MoneyFactory::toDecimalString($assessment->property_detail->net_amount));
        $this->assertSame('20.00', MoneyFactory::toDecimalString($assessment->fire_department_detail->net_amount));
        $this->assertSame('10.00', MoneyFactory::toDecimalString($assessment->environmental_detail->net_amount));
        $this->assertNull($assessment->street_lighting_detail);
        $this->assertSame('5.00', MoneyFactory::toDecimalString($assessment->surcharge_interest));
    }

    public function test_flags_trigger_on_predial_discounts_only(): void
    {
        // A surcharge-only interest discount must not enable the predial discount columns (v0.1 behavior).
        $assessment = $this->makeAssessment(['fiscal_year' => 2026, 'total' => 120], [
            ['type' => RateSettingType::PROPERTY->value, 'value' => 100],
            ['type' => RateSettingType::FIRE_DEPARTMENT->value, 'value' => 20, 'interest' => 4, 'interest_discount' => 4],
        ]);

        $flags = AssessmentLiquidationTable::flags([$assessment]);

        $this->assertTrue($flags['bomberil']);
        $this->assertFalse($flags['ambiental']);
        $this->assertFalse($flags['alumbrado']);
        $this->assertFalse($flags['descuento_interes']);
        $this->assertFalse($flags['descuento_incentivo']);

        $discounted = $this->makeAssessment(['fiscal_year' => 2025, 'total' => 90], [
            ['type' => RateSettingType::PROPERTY->value, 'value' => 100, 'incentive_discount' => 10, 'interest' => 5, 'interest_discount' => 5],
        ]);

        $flags = AssessmentLiquidationTable::flags([$assessment, $discounted]);

        $this->assertTrue($flags['descuento_interes']);
        $this->assertTrue($flags['descuento_incentivo']);
    }

    public function test_totals_aggregate_all_columns_including_surcharge_interest_discounts(): void
    {
        $assessments = [
            $this->makeAssessment(['fiscal_year' => 2026, 'total' => 130], [
                ['type' => RateSettingType::PROPERTY->value, 'value' => 100, 'incentive_discount' => 10, 'interest' => 8, 'interest_discount' => 2],
                ['type' => RateSettingType::FIRE_DEPARTMENT->value, 'value' => 20, 'interest' => 3, 'interest_discount' => 1],
                ['type' => RateSettingType::ENVIRONMENTAL->value, 'value' => 10, 'interest' => 2, 'interest_discount' => 1],
            ]),
            $this->makeAssessment(['fiscal_year' => 2025, 'total' => 70], [
                ['type' => RateSettingType::PROPERTY->value, 'value' => 50, 'interest' => 4],
                ['type' => RateSettingType::STREET_LIGHTING->value, 'value' => 15],
            ]),
        ];

        $totals = AssessmentLiquidationTable::totals($assessments);

        $this->assertSame('140.00', MoneyFactory::toDecimalString($totals['predial']));
        $this->assertSame('10.00', MoneyFactory::toDecimalString($totals['predial_descuento']));
        $this->assertSame('12.00', MoneyFactory::toDecimalString($totals['predial_intereses']));
        $this->assertSame('2.00', MoneyFactory::toDecimalString($totals['predial_descuento_intereses']));
        $this->assertSame('20.00', MoneyFactory::toDecimalString($totals['bomberil']));
        $this->assertSame('3.00', MoneyFactory::toDecimalString($totals['bomberil_intereses']));
        $this->assertSame('1.00', MoneyFactory::toDecimalString($totals['bomberil_descuento_intereses']));
        $this->assertSame('10.00', MoneyFactory::toDecimalString($totals['ambiental']));
        $this->assertSame('2.00', MoneyFactory::toDecimalString($totals['ambiental_intereses']));
        $this->assertSame('1.00', MoneyFactory::toDecimalString($totals['ambiental_descuento_intereses']));
        $this->assertSame('15.00', MoneyFactory::toDecimalString($totals['alumbrado']));
        $this->assertSame('5.00', MoneyFactory::toDecimalString($totals['sobretasas_intereses']));
        $this->assertSame('200.00', MoneyFactory::toDecimalString($totals['total']));
    }
}
