<?php

namespace Tests\Private\Unit;

use App\Private\Exceptions\Treasury\PropertyTaxInvalidNoticeYearsException;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PersuasiveNoticeYearsTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $statute = Statute::create([
            'name' => 'Test statute',
            'applies_from_year' => 2020,
            'interest_start_year' => 2100,
        ]);

        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
            'applies_from_year' => 2020,
        ]);
    }

    /**
     * Property with outstanding debt for fiscal years 2024, 2025 and 2026.
     */
    protected function makeIndebtedProperty(): Property
    {
        return PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2024, 'appraisal_value' => 10000])
            ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'appraisal_value' => 10000])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();
    }

    protected function service(): PropertyTaxDocumentGenerationService
    {
        return app(PropertyTaxDocumentGenerationService::class);
    }

    public function test_summarizes_older_debt_as_prior_years_aggregate(): void
    {
        $property = $this->makeIndebtedProperty();

        $notice = $this->service()->generateAndPersistPersuasiveNoticeForProperty(
            property: $property,
            filter_years: [2025, 2026],
            now: Carbon::parse('2026-02-01'),
        );

        $this->assertEquals([2025, 2026], collect($notice->years)->sort()->values()->all());
        $this->assertEquals(2024, $notice->prior_years_from);
        $this->assertEquals(2024, $notice->prior_years_to);
        $this->assertEquals(100.0, (float) $notice->prior_years_amount);
        $this->assertEquals(200.0, (float) $notice->amount);
    }

    public function test_no_prior_years_aggregate_when_all_years_are_selected(): void
    {
        $property = $this->makeIndebtedProperty();

        $notice = $this->service()->generateAndPersistPersuasiveNoticeForProperty(
            property: $property,
            filter_years: [2024, 2025, 2026],
            now: Carbon::parse('2026-02-01'),
        );

        $this->assertNull($notice->prior_years_amount);
        $this->assertNull($notice->prior_years_from);
        $this->assertNull($notice->prior_years_to);
    }

    public function test_rejects_non_consecutive_years(): void
    {
        $property = $this->makeIndebtedProperty();

        $this->expectException(PropertyTaxInvalidNoticeYearsException::class);

        $this->service()->generateAndPersistPersuasiveNoticeForProperty(
            property: $property,
            filter_years: [2024, 2026],
            now: Carbon::parse('2026-02-01'),
        );
    }

    public function test_rejects_years_not_starting_from_the_latest_year_with_debt(): void
    {
        $property = $this->makeIndebtedProperty();

        $this->expectException(PropertyTaxInvalidNoticeYearsException::class);

        $this->service()->generateAndPersistPersuasiveNoticeForProperty(
            property: $property,
            filter_years: [2024, 2025],
            now: Carbon::parse('2026-02-01'),
        );
    }
}
