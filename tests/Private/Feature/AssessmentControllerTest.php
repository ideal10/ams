<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\InterestRate;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyRecordFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class AssessmentControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    /**
     * The Show page renders each assessment detail's concept-rate "why this
     * rate" tooltip, which needs the property type/economic destination/fiscal
     * unit range lookups to resolve filter values into names.
     */
    public function test_show_includes_property_tax_lookups_for_assessment_detail_tooltips(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 2, 'late_rate' => 0, 'current_rate' => 0]);

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );
        $assessment = $invoice->assessments->firstOrFail();

        $response = $this->actingAs($this->user, 'private')->get(route(
            'private.treasury.assessments.show',
            ['assessment' => $assessment->id],
        ));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/assessments/Show')
            ->has('lookups.propertyTypes')
            ->has('lookups.economicDestinations')
            ->has('lookups.fiscalUnitRanges')
            ->where('assessment.details.0.type', 'property')
        );
    }

    /**
     * A property has roughly one assessment per fiscal year, so the list is
     * sent whole and searched/sorted in the browser instead of paginated.
     */
    public function test_index_sends_every_assessment_of_the_property_newest_first_without_pagination(): void
    {
        $property = PropertyFactory::new()->create();
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2000]);

        foreach (range(2005, 2024) as $year) {
            $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => $year]);

            Assessment::forceCreate([
                'fiscal_year' => $year,
                'total_value' => 1000,
                'total' => 1000,
                'record_id' => $record->id,
                'statute_id' => $statute->id,
            ]);
        }

        $response = $this->actingAs($this->user, 'private')->get(route('private.treasury.properties.assessments.index', $property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/assessments/Index')
            ->has('assessments', 20)
            ->where('assessments.0.fiscal_year', fn ($year) => (int) $year === 2024)
            ->where('assessments.19.fiscal_year', fn ($year) => (int) $year === 2005)
        );
    }
}
