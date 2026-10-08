<?php

namespace Tests\Private\Feature\Api\Financiero;

use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyOwnerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Private\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

class PropertyOwnerControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();
    }

    public function test_index_returns_the_owners_of_the_requested_fiscal_year(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $property = PropertyFactory::new()->create();
        PropertyOwnerFactory::new()->for($property)->create(['fiscal_year' => 2024, 'identification_number' => '111']);
        PropertyOwnerFactory::new()->for($property)->create(['fiscal_year' => 2023, 'identification_number' => '222']);

        $response = $this->getJson(route('private.api.financiero.property-tax.owners.index', $property).'?fiscal_year=2024');

        $response->assertOk()->assertJsonCount(1)->assertJsonPath('0.identification_number', '111');
    }

    public function test_index_requires_a_fiscal_year_and_the_read_ability(): void
    {
        $property = PropertyFactory::new()->create();

        $this->actAsFinanciero(['property-tax:read']);
        $this->getJson(route('private.api.financiero.property-tax.owners.index', $property))->assertUnprocessable();

        $this->actAsFinanciero(['payroll:read']);
        $this->getJson(route('private.api.financiero.property-tax.owners.index', $property).'?fiscal_year=2024')->assertForbidden();
    }
}
