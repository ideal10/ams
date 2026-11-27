<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Models\FinancieroServicePrincipal;
use Database\Factories\FinancieroServicePrincipalFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyOwnerFactory;
use Database\Factories\Private\Models\Treasury\PropertyRecordFactory;
use Laravel\Sanctum\Sanctum;
use Tests\TenantTestCase;

class ExogenaReportControllerTest extends TenantTestCase
{
    private FinancieroServicePrincipal $principal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->principal = FinancieroServicePrincipalFactory::new()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    }

    public function test_index_reports_the_real_co_owner_count_for_the_fiscal_year(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        $property = PropertyFactory::new()->create();

        PropertyRecordFactory::new()->for($property)->create([
            'fiscal_year' => 2024,
            'address' => 'Calle 1 # 2-3',
        ]);

        PropertyOwnerFactory::new()->for($property)->create([
            'fiscal_year' => 2024,
            'is_main' => true,
            'identification_number' => '111111111',
        ]);
        PropertyOwnerFactory::new()->for($property)->create([
            'fiscal_year' => 2024,
            'is_main' => false,
            'identification_number' => '222222222',
        ]);
        PropertyOwnerFactory::new()->for($property)->create([
            'fiscal_year' => 2024,
            'is_main' => false,
            'identification_number' => '333333333',
        ]);
        // A different fiscal year's owner must not be counted.
        PropertyOwnerFactory::new()->for($property)->create([
            'fiscal_year' => 2023,
            'is_main' => true,
            'identification_number' => '444444444',
        ]);

        $response = $this->getJson(route('private.api.financiero.property-tax.exogena-1476.index', [
            'fiscal_year' => 2024,
        ]));

        $response->assertOk();
        $response->assertJsonFragment([
            'owner_identification_number' => '111111111',
            'owner_count' => 3,
        ]);
    }

    public function test_index_defaults_owner_count_to_one_when_property_has_no_owner_records(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        $property = PropertyFactory::new()->create();

        PropertyRecordFactory::new()->for($property)->create([
            'fiscal_year' => 2024,
            'address' => 'Calle 1 # 2-3',
        ]);

        $response = $this->getJson(route('private.api.financiero.property-tax.exogena-1476.index', [
            'fiscal_year' => 2024,
        ]));

        $response->assertOk();
        $response->assertJsonFragment(['owner_count' => 1]);
    }

    public function test_index_requires_authentication(): void
    {
        $response = $this->getJson(route('private.api.financiero.property-tax.exogena-1476.index', [
            'fiscal_year' => 2024,
        ]));

        $response->assertUnauthorized();
    }

    public function test_index_reports_the_appraisal_value_as_a_whole_unit_string(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        $property = PropertyFactory::new()->create();

        PropertyRecordFactory::new()->for($property)->create([
            'fiscal_year' => 2024,
            'address' => 'Calle 1 # 2-3',
            'appraisal_value' => '1000.10',
        ]);

        $response = $this->getJson(route('private.api.financiero.property-tax.exogena-1476.index', [
            'fiscal_year' => 2024,
        ]));

        $response->assertOk();
        $response->assertJsonPath('0.appraisal_value', '1001');
    }
}
