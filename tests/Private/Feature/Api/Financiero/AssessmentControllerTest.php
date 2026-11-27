<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Models\FinancieroServicePrincipal;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use Database\Factories\FinancieroServicePrincipalFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyRecordFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\StatuteFactory;
use Laravel\Sanctum\Sanctum;
use Tests\TenantTestCase;

class AssessmentControllerTest extends TenantTestCase
{
    private FinancieroServicePrincipal $principal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->principal = FinancieroServicePrincipalFactory::new()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    }

    public function test_index_returns_only_the_given_fiscal_years_assessment_when_fiscal_year_is_passed(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        $property = PropertyFactory::new()->create();
        $statute = StatuteFactory::new()->create();

        $record2023 = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2023]);
        $record2024 = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2024]);

        Assessment::forceCreate([
            'fiscal_year' => 2023,
            'total_value' => 1000,
            'total' => 1000,
            'record_id' => $record2023->id,
            'statute_id' => $statute->id,
        ]);
        Assessment::forceCreate([
            'fiscal_year' => 2024,
            'total_value' => 2000,
            'total' => 2000,
            'record_id' => $record2024->id,
            'statute_id' => $statute->id,
        ]);

        $response = $this->getJson(route('private.api.financiero.property-tax.assessments.index', [
            'property' => $property->id,
            'fiscal_year' => 2024,
        ]));

        $response->assertOk();
        $response->assertJsonCount(1);
        $response->assertJsonFragment(['fiscal_year' => 2024]);
        $response->assertJsonMissing(['fiscal_year' => 2023]);
    }

    public function test_index_returns_every_assessment_when_fiscal_year_is_omitted(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        $property = PropertyFactory::new()->create();
        $statute = StatuteFactory::new()->create();

        $record2023 = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2023]);
        $record2024 = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2024]);

        Assessment::forceCreate([
            'fiscal_year' => 2023,
            'total_value' => 1000,
            'total' => 1000,
            'record_id' => $record2023->id,
            'statute_id' => $statute->id,
        ]);
        Assessment::forceCreate([
            'fiscal_year' => 2024,
            'total_value' => 2000,
            'total' => 2000,
            'record_id' => $record2024->id,
            'statute_id' => $statute->id,
        ]);

        $response = $this->getJson(route('private.api.financiero.property-tax.assessments.index', [
            'property' => $property->id,
        ]));

        $response->assertOk();
        $response->assertJsonCount(2);
    }

    public function test_index_requires_authentication(): void
    {
        $property = PropertyFactory::new()->create();

        $response = $this->getJson(route('private.api.financiero.property-tax.assessments.index', [
            'property' => $property->id,
        ]));

        $response->assertUnauthorized();
    }

    public function test_index_rounds_money_up_to_whole_units_for_financiero(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        $property = PropertyFactory::new()->create();
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2024]);

        Assessment::forceCreate([
            'fiscal_year' => 2024,
            'total_value' => '1000.40',
            'total' => '1234.01',
            'record_id' => $record->id,
            'statute_id' => StatuteFactory::new()->create()->id,
        ]);

        $response = $this->getJson(route('private.api.financiero.property-tax.assessments.index', [
            'property' => $property->id,
        ]));

        $response->assertOk();
        $response->assertJsonPath('0.total', '1235');
        $response->assertJsonPath('0.total_value', '1001');
    }
}
