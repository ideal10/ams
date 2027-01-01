<?php

namespace Tests\Office\Feature;

use App\Models\FinancieroServicePrincipal;
use App\Office\Models\Treasury\PropertyTax\EconomicDestination;
use App\Office\Models\Treasury\PropertyType;
use App\Office\Support\LocalDate;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Tests\TenantTestCase;

class PropertySearchControllerTest extends TenantTestCase
{
    /**
     * Deliberately uses a real bearer-token header instead of Sanctum::actingAs() — this is the
     * only test in the suite that exercises the financiero_service guard's actual token-lookup
     * path end-to-end. It caught a real bug where FinancieroServiceGuard's predecessor (the
     * shared Sanctum guard) silently 401'd every request, see FinancieroServiceGuard/
     * FinancieroServiceToken. Do not "simplify" this to Sanctum::actingAs().
     */
    public function test_search_includes_property_type_and_economic_destination_on_latest_record(): void
    {
        $propertyType = PropertyType::create(['code' => 'RES', 'name' => 'Residencial']);
        $economicDestination = EconomicDestination::create(['name' => 'Vivienda']);

        $property = PropertyFactory::new()
            ->hasRecords(1, [
                'fiscal_year' => LocalDate::at()->year,
                'property_type_id' => $propertyType->id,
                'economic_destination_id' => $economicDestination->id,
            ])
            ->create();

        $principal = tenancy()->central(fn () => FinancieroServicePrincipal::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'test-principal',
        ]));

        $token = $principal->createToken('test', ['property-tax:read'])->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/office/api/financiero/property-tax/properties?search='.$property->cadastral_code);

        $response->assertOk();

        $data = $response->json('data.0');

        $this->assertSame($property->id, $data['id']);
        $this->assertSame('Residencial', $data['latest_record']['property_type']['name']);
        $this->assertSame('Vivienda', $data['latest_record']['economic_destination']['name']);
    }
}
