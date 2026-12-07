<?php

namespace Tests\Office\Feature\Api\Financiero;

use App\Office\Models\EntitySetting;
use Tests\Office\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

class PayrollOperatorSettingControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();
    }

    public function test_show_returns_the_tenant_payroll_operator(): void
    {
        $this->updateEntitySettings(['payroll_operator' => 'siigo']);
        $this->actAsFinanciero(['payroll:read']);

        $this->getJson(route('office.api.financiero.payroll.operator-setting.show'))
            ->assertOk()
            ->assertExactJson(['payroll_operator' => 'siigo']);
    }

    public function test_update_stores_the_operator_with_the_write_ability(): void
    {
        $this->actAsFinanciero(['payroll:write']);

        $this->putJson(route('office.api.financiero.payroll.operator-setting.update'), ['payroll_operator' => 'nomina-facil'])
            ->assertOk()
            ->assertJson(['payroll_operator' => 'nomina-facil']);

        $this->assertSame('nomina-facil', EntitySetting::current()->payroll_operator);
    }

    public function test_abilities_are_enforced_in_both_directions(): void
    {
        $this->actAsFinanciero(['payroll:read']);
        $this->putJson(route('office.api.financiero.payroll.operator-setting.update'), ['payroll_operator' => 'x'])->assertForbidden();

        $this->actAsFinanciero(['payroll:write']);
        $this->getJson(route('office.api.financiero.payroll.operator-setting.show'))->assertForbidden();
    }

    public function test_update_requires_an_operator_name(): void
    {
        $this->actAsFinanciero(['payroll:write']);

        $this->putJson(route('office.api.financiero.payroll.operator-setting.update'), [])->assertUnprocessable();
    }
}
