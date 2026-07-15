<?php

namespace Tests\Private\Feature;

use App\Models\FinancieroServicePrincipal;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\PropertyType;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PropertySearchControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_search_includes_property_type_and_economic_destination_on_latest_record(): void
    {
        $propertyType = PropertyType::create(['code' => 'RES', 'name' => 'Residencial']);
        $economicDestination = EconomicDestination::create(['name' => 'Vivienda']);

        $property = PropertyFactory::new()
            ->hasRecords(1, [
                'fiscal_year' => now()->year,
                'property_type_id' => $propertyType->id,
                'economic_destination_id' => $economicDestination->id,
            ])
            ->create();

        $token = tenancy()->central(function () {
            $principal = FinancieroServicePrincipal::create([
                'tenant_id' => $this->tenant->id,
                'name' => 'test-principal',
            ]);

            return $principal->createToken('test', ['property-tax:read'])->plainTextToken;
        });

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/private/api/financiero/property-tax/properties?search='.$property->cadastral_code);

        $response->assertOk();

        $data = $response->json('data.0');

        $this->assertSame($property->id, $data['id']);
        $this->assertSame('Residencial', $data['latest_record']['property_type']['name']);
        $this->assertSame('Vivienda', $data['latest_record']['economic_destination']['name']);
    }
}
