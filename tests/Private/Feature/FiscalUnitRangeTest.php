<?php

namespace Tests\Private\Feature;

use App\Private\Models\Treasury\FiscalUnit;
use App\Private\Models\Treasury\FiscalUnitRange;
use App\Private\Models\Treasury\FiscalUnitValue;
use Tests\TenantTestCase;

class FiscalUnitRangeTest extends TenantTestCase
{
    private function unitWithValues(array $valuesByYear): FiscalUnit
    {
        $unit = FiscalUnit::create(['name' => 'UVT']);

        foreach ($valuesByYear as $year => $value) {
            FiscalUnitValue::create(['value' => $value, 'applies_in_year' => $year, 'unit_id' => $unit->id]);
        }

        return $unit;
    }

    private function range(FiscalUnit $unit, ?float $start, ?float $end): FiscalUnitRange
    {
        return FiscalUnitRange::create(['name' => 'range', 'start' => $start, 'end' => $end, 'unit_id' => $unit->id]);
    }

    public function test_an_appraisal_is_measured_in_the_unit_value_of_its_own_fiscal_year(): void
    {
        $unit = $this->unitWithValues([2019 => 34_000, 2020 => 35_000]);
        $range = $this->range($unit, 1, 570);

        // 20,000,000 is 588.2 units in 2019 (rounds up to 589) but 571.4 in 2020 (572).
        $this->assertFalse($range->isInRange(20_000_000, 2019));
        $this->assertFalse($range->isInRange(20_000_000, 2020));
        $this->assertTrue($range->isInRange(19_900_000, 2020)); // 568.6 => 569
    }

    public function test_the_converted_appraisal_is_rounded_up_to_a_whole_unit(): void
    {
        $unit = $this->unitWithValues([2025 => 1_000]);
        $range = $this->range($unit, 10, 10);

        $this->assertTrue($range->isInRange(9_001, 2025), '9.001 units counts as 10');
        $this->assertFalse($range->isInRange(10_001, 2025), '10.001 units counts as 11');
    }

    public function test_an_exact_multiple_of_the_unit_value_is_not_pushed_to_the_next_unit(): void
    {
        $unit = $this->unitWithValues([2025 => 47_065.1]);
        $range = $this->range($unit, 3, 3);

        // 3 x 47,065.1 divided by 47,065.1 can come out as 3.0000000000000004: it is still 3 units.
        $this->assertTrue($range->isInRange(3 * 47_065.1, 2025));
    }

    public function test_a_year_without_a_value_uses_the_latest_earlier_one(): void
    {
        $unit = $this->unitWithValues([2024 => 1_000, 2025 => 2_000]);
        $range = $this->range($unit, 5, 5);

        // 2026 has no value yet: 2025's 2,000 applies, so 10,000 is 5 units.
        $this->assertTrue($range->isInRange(10_000, 2026));
        // 2024's 1,000 applies in 2024: 10,000 is 10 units, outside 5..5.
        $this->assertFalse($range->isInRange(10_000, 2024));
    }

    public function test_a_unit_without_values_leaves_the_amount_unconverted(): void
    {
        $unit = FiscalUnit::create(['name' => 'Unidad']);
        $range = $this->range($unit, 100, null);

        $this->assertTrue($range->isInRange(150, 2025));
        $this->assertFalse($range->isInRange(50, 2025));
    }
}
