<?php

namespace Tests\Private\Feature\Api\Financiero;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Private\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

class PayrollOperatorSettingControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();
    }

    public function test_show_returns_the_tenant_payroll_operator(): void
    {
        $this->tenant->update(['payroll_operator' => 'siigo']);
        $this->actAsFinanciero(['payroll:read']);

        $this->getJson(route('private.api.financiero.payroll.operator-setting.show'))
            ->assertOk()
            ->assertExactJson(['payroll_operator' => 'siigo']);
    }

    public function test_update_stores_the_operator_with_the_write_ability(): void
    {
        $this->actAsFinanciero(['payroll:write']);

        $this->putJson(route('private.api.financiero.payroll.operator-setting.update'), ['payroll_operator' => 'nomina-facil'])
            ->assertOk()
            ->assertJson(['payroll_operator' => 'nomina-facil']);

        $this->assertSame('nomina-facil', $this->tenant->fresh()->payroll_operator);
    }

    public function test_abilities_are_enforced_in_both_directions(): void
    {
        $this->actAsFinanciero(['payroll:read']);
        $this->putJson(route('private.api.financiero.payroll.operator-setting.update'), ['payroll_operator' => 'x'])->assertForbidden();

        $this->actAsFinanciero(['payroll:write']);
        $this->getJson(route('private.api.financiero.payroll.operator-setting.show'))->assertForbidden();
    }

    public function test_update_requires_an_operator_name(): void
    {
        $this->actAsFinanciero(['payroll:write']);

        $this->putJson(route('private.api.financiero.payroll.operator-setting.update'), [])->assertUnprocessable();
    }
}
