<?php

namespace Tests\Organization\Unit\Treasury;

use Tests\TestTenantCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Organization\Models\Treasury\InterestRate;
use App\Organization\Services\Treasury\LateInterestCalculator;
use Illuminate\Support\Carbon;

class LateInterestCalculatorTest extends TestTenantCase
{
    // use RefreshDatabase;

    public function test_calculate_late_interest(): void
    {
        $date = Carbon::create(2025, 1, 30);

        $interest_rate = InterestRate::make([
            'late_rate' => 12.0, // 12% monthly interest rate
            'applies_in_year' => $date->year,
            'applies_in_month' => $date->month,
        ]);

        $from = $date->copy()->subDays(15); // 15 days late
        $to = $date; // today
        $value = 100_000.0; // principal amount

        $calculator = new LateInterestCalculator($from, $to, $interest_rate);
        $late_interest = $calculator->calculate($value);

        $this->assertEquals(494.0, $late_interest);
    }
}
