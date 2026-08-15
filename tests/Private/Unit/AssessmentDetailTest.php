<?php

namespace Tests\Private\Unit;

use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\ConceptRate;
use App\Private\Support\Money\MoneyFactory;
use Tests\TenantTestCase;

class AssessmentDetailTest extends TenantTestCase
{
    private function makeDetail(?float $minValue, float $value, float $incentiveDiscount, float $netValue): AssessmentDetail
    {
        $concept = new Concept(['min_value' => $minValue]);
        $rate = new ConceptRate(['value' => 10, 'divisor' => 1000]);
        $rate->setRelation('concept', $concept);

        $detail = new AssessmentDetail([
            'value' => $value,
            'incentive_discount' => $incentiveDiscount,
            'net_value' => $netValue,
        ]);
        $detail->setRelation('conceptRate', $rate);

        return $detail;
    }

    public function test_min_value_applied_is_true_when_net_value_equals_the_concept_floor(): void
    {
        // Naturally calculated net (15 - 0) is below the concept's 20 floor,
        // so the calculator would have replaced it with 20.
        $detail = $this->makeDetail(minValue: 20, value: 15, incentiveDiscount: 0, netValue: 20);

        $this->assertTrue($detail->min_value_applied);
        $this->assertTrue(
            MoneyFactory::fromDecimalString($detail->pre_floor_net_value)->equals(MoneyFactory::fromDecimalString('15'))
        );
    }

    public function test_min_value_applied_is_false_when_net_value_exceeds_the_concept_floor(): void
    {
        $detail = $this->makeDetail(minValue: 20, value: 50, incentiveDiscount: 0, netValue: 50);

        $this->assertFalse($detail->min_value_applied);
        $this->assertTrue(
            MoneyFactory::fromDecimalString($detail->pre_floor_net_value)->equals(MoneyFactory::fromDecimalString('50'))
        );
    }

    public function test_min_value_applied_is_false_when_concept_has_no_min_value(): void
    {
        $detail = $this->makeDetail(minValue: null, value: 15, incentiveDiscount: 0, netValue: 15);

        $this->assertFalse($detail->min_value_applied);
    }

    public function test_pre_floor_net_value_subtracts_incentive_discount(): void
    {
        $detail = $this->makeDetail(minValue: null, value: 100, incentiveDiscount: 10, netValue: 90);

        $this->assertTrue(
            MoneyFactory::fromDecimalString($detail->pre_floor_net_value)->equals(MoneyFactory::fromDecimalString('90'))
        );
    }
}
