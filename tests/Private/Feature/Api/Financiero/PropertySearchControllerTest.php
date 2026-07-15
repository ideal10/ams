<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Models\FinancieroServicePrincipal;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\PropertyType;
use Database\Factories\FinancieroServicePrincipalFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyOwnerFactory;
use Database\Factories\Private\Models\Treasury\PropertyRecordFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\StatuteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TenantTestCase;

class PropertySearchControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private FinancieroServicePrincipal $principal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->principal = FinancieroServicePrincipalFactory::new()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    }

    public function test_lookup_returns_property_owner_and_assessment_by_cadastral_code_and_owner_id(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        $property = PropertyFactory::new()->create(['cadastral_code' => '000123456']);

        $economicDestination = EconomicDestination::factory()->create(['name' => 'Residencial']);
        $propertyType = PropertyType::factory()->create(['name' => 'Urbano']);

        $record = PropertyRecordFactory::new()->for($property)->create([
            'fiscal_year' => 2024,
            'rate_per_mille' => 6.5,
            'economic_destination_id' => $economicDestination->id,
            'property_type_id' => $propertyType->id,
        ]);

        PropertyOwnerFactory::new()->for($property)->create([
            'identification_number' => '123456789',
            'is_main' => true,
            'name' => 'Jane Doe',
        ]);

        $statute = StatuteFactory::new()->create();

        Assessment::forceCreate([
            'fiscal_year' => 2024,
            'total_value' => 1000,
            'total' => 1000,
            'record_id' => $record->id,
            'statute_id' => $statute->id,
        ]);

        $response = $this->getJson(route('private.api.financiero.property-tax.properties.lookup', [
            'cadastral_code' => '000123456',
            'identification_number' => '123456789',
        ]));

        $response->assertOk();
        $response->assertJson([
            'id' => $property->id,
            'cadastral_code' => '000123456',
            'identification_number' => '123456789',
            'owner_name' => 'Jane Doe',
            'rate_per_mille' => 6.5,
            'fiscal_year' => 2024,
            'economic_destination' => 'Residencial',
            'property_type' => 'Urbano',
        ]);
    }

    public function test_lookup_returns_404_when_no_property_matches(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        $response = $this->getJson(route('private.api.financiero.property-tax.properties.lookup', [
            'cadastral_code' => 'does-not-exist',
            'identification_number' => '000000000',
        ]));

        $response->assertNotFound();
        $response->assertJson(['data' => null]);
    }

    public function test_lookup_requires_authentication(): void
    {
        $response = $this->getJson(route('private.api.financiero.property-tax.properties.lookup', [
            'cadastral_code' => '000123456',
            'identification_number' => '123456789',
        ]));

        $response->assertUnauthorized();
    }
}
