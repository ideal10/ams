<?php

namespace Tests\Office\Feature;

use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\PropertyTaxCalculationInspector;
use Carbon\Carbon;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Tests\TenantTestCase;

class CalculationDebugTest extends TenantTestCase
{
    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));
        $this->user = OfficeUserFactory::new()->create();
    }

    /**
     * 2024 has no statute (error), 2025 is paid, 2026 is unpaid; the real service would only return 2026.
     */
    private function makeProperty(): Property
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2024, 'appraisal_value' => 10000])
            ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'appraisal_value' => 10000, 'paid_at' => Carbon::parse('2025-03-01')])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2025]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 2, 'late_rate' => 0, 'current_rate' => 0]);

        return $property;
    }

    public function test_inspector_reports_every_year_including_paid_and_failing_ones(): void
    {
        $report = app(PropertyTaxCalculationInspector::class)->inspect($this->makeProperty());

        $byYear = collect($report['years'])->keyBy('fiscal_year');

        $this->assertSame([2024, 2025, 2026], $byYear->keys()->all());
        $this->assertSame('error', $byYear[2024]['status']);
        $this->assertNotEmpty($byYear[2024]['error']);
        $this->assertSame('calculated', $byYear[2025]['status']);
        $this->assertTrue($byYear[2025]['is_paid']);
        $this->assertSame('calculated', $byYear[2026]['status']);
        $this->assertFalse($byYear[2026]['is_paid']);
        $this->assertNotNull($byYear[2026]['totals']['total']);
        $this->assertSame(2025, $byYear[2026]['context']['previous_year']['fiscal_year']);
    }

    public function test_inspector_filters_the_reported_years_only(): void
    {
        $report = app(PropertyTaxCalculationInspector::class)->inspect($this->makeProperty(), years: [2026]);

        $this->assertSame([2026], array_column($report['years'], 'fiscal_year'));
        $this->assertSame(2025, $report['years'][0]['context']['previous_year']['fiscal_year']);
    }

    public function test_inspector_persists_nothing(): void
    {
        $property = $this->makeProperty();
        $assessments = Assessment::count();

        app(PropertyTaxCalculationInspector::class)->inspect($property);

        $this->assertSame($assessments, Assessment::count());
        $this->assertNull($property->records()->where('fiscal_year', 2026)->first()->rate_per_mille);
    }

    public function test_debug_page_is_not_found_when_app_debug_is_off(): void
    {
        config(['app.debug' => false]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.calculation_debug', $this->makeProperty(), false))
            ->assertNotFound();
    }

    public function test_debug_page_renders_the_inspection_when_app_debug_is_on(): void
    {
        config(['app.debug' => true]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.calculation_debug', $this->makeProperty(), false).'?years[]=2026')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/property-tax/CalculationDebug')
                ->has('inspection.years', 1)
                ->where('inspection.years.0.fiscal_year', 2026));
    }

    public function test_entry_page_asks_for_a_property_when_app_debug_is_on(): void
    {
        config(['app.debug' => true]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.calculation_debug.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/property-tax/CalculationDebug')
                ->where('property', null)
                ->where('inspection', null));
    }

    public function test_entry_page_is_not_found_when_app_debug_is_off(): void
    {
        config(['app.debug' => false]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.calculation_debug.index'))
            ->assertNotFound();
    }
}
