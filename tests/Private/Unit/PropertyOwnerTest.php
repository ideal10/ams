<?php

namespace Tests\Private\Unit;

use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TenantTestCase;

class PropertyOwnerTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_main_as_of_resolves_the_exact_year_main_owner(): void
    {
        $property = PropertyFactory::new()->create();
        $property->owners()->create(['fiscal_year' => 2023, 'name' => 'Old owner', 'identification_type' => 'cc', 'identification_number' => '111', 'order' => 1, 'is_main' => true]);
        $property->owners()->create(['fiscal_year' => 2024, 'name' => 'Other owner', 'identification_type' => 'cc', 'identification_number' => '222', 'order' => 1, 'is_main' => false]);
        $property->owners()->create(['fiscal_year' => 2024, 'name' => 'Main owner', 'identification_type' => 'cc', 'identification_number' => '333', 'order' => 2, 'is_main' => true]);

        $owner = $property->owners()->mainAsOf(2024)->first();

        $this->assertSame('333', $owner->identification_number);
    }

    public function test_main_as_of_falls_back_to_the_closest_earlier_year_when_none_is_main(): void
    {
        Log::spy();

        $property = PropertyFactory::new()->create();
        $property->owners()->create(['fiscal_year' => 2021, 'name' => 'Should be skipped (older)', 'identification_type' => 'cc', 'identification_number' => '111', 'order' => 1, 'is_main' => true]);
        $property->owners()->create(['fiscal_year' => 2022, 'name' => 'Lowest order', 'identification_type' => 'cc', 'identification_number' => '222', 'order' => 1, 'is_main' => false]);
        $property->owners()->create(['fiscal_year' => 2022, 'name' => 'Higher order', 'identification_type' => 'cc', 'identification_number' => '333', 'order' => 2, 'is_main' => false]);

        $owner = $property->owners()->mainAsOf(2024)->first();

        $this->assertSame('222', $owner->identification_number);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_main_as_of_never_selects_a_later_year_than_requested(): void
    {
        $property = PropertyFactory::new()->create();
        $property->owners()->create(['fiscal_year' => 2025, 'name' => 'Newer owner', 'identification_type' => 'cc', 'identification_number' => '999', 'order' => 1, 'is_main' => true]);

        $owner = $property->owners()->mainAsOf(2024)->first();

        $this->assertNull($owner);
    }

    public function test_main_as_of_returns_null_when_the_property_has_no_owners(): void
    {
        $property = PropertyFactory::new()->create();

        $this->assertNull($property->owners()->mainAsOf(2024)->first());
    }
}
