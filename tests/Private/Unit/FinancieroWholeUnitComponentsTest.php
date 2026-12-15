<?php

namespace Tests\Private\Unit;

use App\Private\Services\Financiero\PropertyTax\YearAmounts;
use App\Private\Services\Financiero\Treasury\FinancieroElectronicPaymentVoucher;
use App\Private\Support\Money\MoneyFactory;
use Tests\TestCase;

class FinancieroWholeUnitComponentsTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function year(array $overrides): array
    {
        $year = ['fiscal_year' => 2024, 'rate_per_mille' => 5.0, 'appraisal' => null];

        foreach (['property', 'property_interest', 'property_interest_discount', 'incentive_discount', 'fire_department', 'fire_department_interest', 'fire_department_interest_discount', 'environmental', 'environmental_interest', 'environmental_interest_discount', 'street_lighting', 'administrative_charge', 'total'] as $key) {
            $year[$key] = MoneyFactory::fromDecimalString($overrides[$key] ?? '0');
        }

        return $year;
    }

    public function test_year_components_add_up_to_the_whole_total(): void
    {
        // 100.20 + 5.20 = 105.40 ceils to 106, but 101 + 6 would be 107.
        $whole = YearAmounts::toWholeUnits($this->year([
            'property' => '100.20', 'property_interest' => '5.20', 'total' => '105.40',
        ]));

        $this->assertSame('106', $whole['total']);
        $this->assertSame('101', $whole['property']);
        $this->assertSame('5', $whole['property_interest']);
    }

    public function test_year_interest_discount_stays_and_interest_absorbs_the_drift(): void
    {
        // total 90.40 + 12.30 - 2.20 = 100.50 -> 101; components 91 + 13 - 3 = 101 already.
        // total 80.20 + 10.20 - 0.10 = 90.30 -> 91; components 81 + 11 - 1 = 91.
        // total 80.20 + 10.30 - 0.20 = 90.30 -> 91; components 81 + 11 - 1 = 91.
        // total 80.40 + 10.40 - 0.50 = 90.30 -> 91; components 81 + 11 - 1 = 91. Drift case below.
        $whole = YearAmounts::toWholeUnits($this->year([
            'property' => '80.20', 'property_interest' => '10.20', 'property_interest_discount' => '0.15', 'total' => '90.25',
        ]));

        $net = (int) $whole['property'] + (int) $whole['property_interest'] - (int) $whole['property_interest_discount'];

        $this->assertSame(91, (int) $whole['total']);
        $this->assertSame((int) $whole['total'], $net);
    }

    public function test_year_without_interest_lets_the_net_amount_absorb_the_drift(): void
    {
        // Two surcharges 10.30 + 20.30 = 30.60 -> 31, components would be 11 + 21 = 32.
        $whole = YearAmounts::toWholeUnits($this->year([
            'fire_department' => '10.30', 'environmental' => '20.30', 'total' => '30.60',
        ]));

        $this->assertSame('31', $whole['total']);
        $this->assertSame(31, (int) $whole['fire_department'] + (int) $whole['environmental']);
    }

    public function test_year_with_the_administrative_charge_adds_up(): void
    {
        $whole = YearAmounts::toWholeUnits($this->year([
            'property' => '100.20', 'administrative_charge' => '2.30', 'total' => '102.50',
        ]));

        $this->assertSame(103, (int) $whole['property'] + (int) $whole['administrative_charge']);
    }

    public function test_detail_components_add_up_to_the_detail_total(): void
    {
        $detail = FinancieroElectronicPaymentVoucher::balanceDetail([
            'type' => 'property', 'gross_value' => '101', 'net_value' => '101', 'incentive_discount' => '0',
            'interest' => '6', 'interest_discount' => '0', 'total' => '106',
        ]);

        $this->assertSame('101', $detail['net_value']);
        $this->assertSame('5', $detail['interest']);
        $this->assertSame(106, (int) $detail['net_value'] + (int) $detail['interest'] - (int) $detail['interest_discount']);
    }

    public function test_detail_without_interest_moves_a_drifted_total_into_the_net_value(): void
    {
        $detail = FinancieroElectronicPaymentVoucher::balanceDetail([
            'type' => 'street_lighting', 'gross_value' => '525', 'net_value' => '525', 'incentive_discount' => '0',
            'interest' => '0', 'interest_discount' => '0', 'total' => '524',
        ]);

        $this->assertSame('524', $detail['net_value']);
        $this->assertSame('0', $detail['interest']);
    }
}
