<?php

namespace Tests\Office\Feature\Api\Financiero;

use App\Enums\TenantFeature;
use App\Office\Enums\Authorization\Permission;
use App\Office\Models\EntitySetting;
use Database\Factories\Office\Models\OfficeUserFactory;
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

    /**
     * Entity staff can also set the operator on the Office entity settings
     * page; the API contract stays the same and both writers share the row.
     */
    public function test_the_api_reads_the_operator_set_in_office(): void
    {
        $this->enableTenantFeatures(TenantFeature::TenantSettings);
        $staff = OfficeUserFactory::new()->withPermissions(Permission::EntitySettingsView, Permission::EntitySettingsManage)->create();

        $this->actingAs($staff, 'office')
            ->patch(route('office.authorization.entity_settings.update'), ['payroll_operator' => 'Asopagos'])
            ->assertSessionHasNoErrors();

        $this->actAsFinanciero(['payroll:read']);

        $this->getJson(route('office.api.financiero.payroll.operator-setting.show'))
            ->assertOk()
            ->assertExactJson(['payroll_operator' => 'Asopagos']);
    }

    public function test_office_shows_the_operator_set_by_the_api(): void
    {
        $this->enableTenantFeatures(TenantFeature::TenantSettings);
        $this->actAsFinanciero(['payroll:write']);
        $this->putJson(route('office.api.financiero.payroll.operator-setting.update'), ['payroll_operator' => 'SOI'])->assertOk();

        $staff = OfficeUserFactory::new()->withPermissions(Permission::EntitySettingsView)->create();

        $this->actingAs($staff, 'office')
            ->get(route('office.authorization.entity_settings.edit'))
            ->assertInertia(fn ($page) => $page->where('settings.payroll_operator', 'SOI'));
    }
}
