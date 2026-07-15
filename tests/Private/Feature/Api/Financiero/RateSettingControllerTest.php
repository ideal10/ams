<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Models\FinancieroServicePrincipal;
use Database\Factories\FinancieroServicePrincipalFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\RateSettingFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\StatuteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TenantTestCase;

class RateSettingControllerTest extends TenantTestCase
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

    public function test_environmental_returns_per_mille_of_appraisal_value_when_no_parent_rate(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        $statute = StatuteFactory::new()->create();

        RateSettingFactory::new()->create([
            'type' => 'environmental',
            'value' => 5.5,
            'divisor' => 1000,
            'parent_rate_type' => null,
            'applies_from_year' => 2024,
            'applies_to_year' => 2024,
            'statute_id' => $statute->id,
        ]);

        $response = $this->getJson(route('private.api.financiero.property-tax.rate-settings.environmental', [
            'fiscal_year' => 2024,
        ]));

        $response->assertOk();
        $response->assertJson([
            'rate' => 5.5,
            'divisor' => 1000,
            'basis' => 'appraisal_value',
        ]);
    }

    public function test_environmental_returns_property_charge_basis_when_parent_rate_is_property(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        $statute = StatuteFactory::new()->create();

        RateSettingFactory::new()->create([
            'type' => 'environmental',
            'value' => 10,
            'divisor' => 100,
            'parent_rate_type' => 'property',
            'applies_from_year' => 2024,
            'applies_to_year' => 2024,
            'statute_id' => $statute->id,
        ]);

        $response = $this->getJson(route('private.api.financiero.property-tax.rate-settings.environmental', [
            'fiscal_year' => 2024,
        ]));

        $response->assertOk();
        $response->assertJson([
            'rate' => 10,
            'divisor' => 100,
            'basis' => 'property_charge',
        ]);
    }

    public function test_environmental_returns_404_when_no_rate_setting_applies(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        $response = $this->getJson(route('private.api.financiero.property-tax.rate-settings.environmental', [
            'fiscal_year' => 1999,
        ]));

        $response->assertNotFound();
        $response->assertJson(['data' => null]);
    }
}
