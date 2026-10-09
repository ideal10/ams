<?php

namespace Tests\Private\Feature;

use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Services\Treasury\PropertyTaxCalculationContextResolver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

class PropertyTaxDiscountResolutionTest extends TenantTestCase
{
    private function resolver(): PropertyTaxCalculationContextResolver
    {
        return app(PropertyTaxCalculationContextResolver::class);
    }

    private function interestDiscount(float $value, ?int $fromYear, bool $active = true): void
    {
        DB::table('property_tax_interest_discounts')->insert([
            'value' => $value,
            'applies_from_year' => $fromYear,
            'applies_to_year' => null,
            'is_active' => $active,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function incentiveDiscount(float $value, int $untilMonth, bool $active = true): void
    {
        DB::table('property_tax_incentive_discounts')->insert([
            'value' => $value,
            'applies_to_month' => $untilMonth,
            'is_active' => $active,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_interest_discount_is_the_latest_one_started_by_the_calculation_year(): void
    {
        $this->interestDiscount(50, 2020);
        $this->interestDiscount(30, 2026);

        $this->assertNull($this->resolver()->resolveInterestDiscount(Carbon::create(2019, 6, 1)));
        $this->assertEquals(50, $this->resolver()->resolveInterestDiscount(Carbon::create(2025, 6, 1))->value);
        $this->assertEquals(30, $this->resolver()->resolveInterestDiscount(Carbon::create(2026, 1, 1))->value);
    }

    public function test_interest_discount_does_not_depend_on_the_fiscal_year_being_paid(): void
    {
        $this->interestDiscount(80, 2025);

        // A 2010 debt settled in 2026 still gets the discount in force in 2026.
        $this->assertEquals(80, $this->resolver()->resolveInterestDiscount(Carbon::create(2026, 3, 1))->value);
    }

    public function test_inactive_discounts_are_ignored(): void
    {
        $this->interestDiscount(80, 2025, active: false);
        $this->interestDiscount(40, 2022);
        $this->incentiveDiscount(15, 3, active: false);
        $this->incentiveDiscount(5, 6);

        $now = Carbon::create(2026, 2, 1);
        $record = new PropertyRecord(['fiscal_year' => 2026]);

        $this->assertEquals(40, $this->resolver()->resolveInterestDiscount($now)->value);
        $this->assertEquals(5, $this->resolver()->resolveIncentiveDiscount($record, $now)->value);
    }

    public function test_incentive_discount_uses_the_earliest_window_that_has_not_closed_yet(): void
    {
        $this->incentiveDiscount(5, 6);
        $this->incentiveDiscount(15, 3);
        $record = new PropertyRecord(['fiscal_year' => 2026]);

        $this->assertEquals(15, $this->resolver()->resolveIncentiveDiscount($record, Carbon::create(2026, 2, 1))->value);
        $this->assertEquals(5, $this->resolver()->resolveIncentiveDiscount($record, Carbon::create(2026, 5, 1))->value);
        $this->assertNull($this->resolver()->resolveIncentiveDiscount($record, Carbon::create(2026, 7, 1)));
    }
}
