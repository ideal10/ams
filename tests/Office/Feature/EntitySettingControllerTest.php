<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Authorization\Permission;
use App\Office\Models\EntitySetting;
use App\Office\Models\OfficeUser;
use Database\Factories\Office\Models\OfficeUserFactory;
use Spatie\Activitylog\Models\Activity;
use Tests\TenantTestCase;

class EntitySettingControllerTest extends TenantTestCase
{
    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = OfficeUserFactory::new()->withPermissions(Permission::EntitySettingsView, Permission::EntitySettingsManage)->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'entity' => 'Municipio de Prueba',
            'department' => 'Meta',
            'identification_type' => 'NIT',
            'identification_number' => '800123456-1',
            'slogan' => 'Progreso',
            'address' => 'Calle 1 No. 2-3',
            'email' => 'alcaldia@example.gov.co',
            'website' => 'https://www.example.gov.co',
            'phone_number' => '3001234567',
            'bank_account' => '111005001',
        ];
    }

    public function test_edit_renders_the_current_settings_and_the_payroll_operator(): void
    {
        $this->updateEntitySettings(['entity' => 'Municipio Actual', 'bank_account' => '999', 'payroll_operator' => 'siigo']);

        $this->actingAs($this->user, 'office')
            ->get(route('office.authorization.entity_settings.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('authorization/entity-settings/Edit')
                ->where('settings.entity', 'Municipio Actual')
                ->where('settings.bank_account', '999')
                ->where('settings.payroll_operator', 'siigo'));
    }

    public function test_update_saves_into_the_single_settings_row(): void
    {
        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, EntitySetting::count());
        $this->assertSame('Municipio de Prueba', EntitySetting::current()->entity);
        $this->assertSame('111005001', EntitySetting::current()->bank_account);
    }

    public function test_update_creates_the_row_for_a_tenant_without_one(): void
    {
        EntitySetting::query()->delete();

        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertSame(1, EntitySetting::count());
        $this->assertSame('Meta', EntitySetting::current()->department);
    }

    public function test_update_never_touches_the_payroll_operator_or_the_invoice_template(): void
    {
        $this->updateEntitySettings(['payroll_operator' => 'siigo', 'persuasive_invoice_template' => 'boxed']);

        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload([
                'payroll_operator' => 'otro',
                'persuasive_invoice_template' => 'coded_header',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('siigo', EntitySetting::current()->payroll_operator);
        $this->assertSame('boxed', EntitySetting::current()->persuasive_invoice_template);
    }

    public function test_update_can_clear_a_value(): void
    {
        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload(['slogan' => null, 'bank_account' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull(EntitySetting::current()->slogan);
        $this->assertNull(EntitySetting::current()->bank_account);
    }

    public function test_update_rejects_invalid_input(): void
    {
        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload([
                'email' => 'not-an-email',
                'website' => 'not a url',
                'entity' => str_repeat('a', 256),
            ]))
            ->assertSessionHasErrors(['email', 'website', 'entity']);
    }

    public function test_a_change_is_audited_for_staff_in_the_settings_log(): void
    {
        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload(['bank_account' => '555']));

        $activity = Activity::query()->where('subject_type', 'entity_setting')->where('event', 'updated')->latest('id')->firstOrFail();

        $this->assertSame('settings', $activity->log_name);
        $this->assertSame($this->user->getKey(), $activity->causer_id);
        $this->assertSame('555', $activity->attribute_changes['attributes']['bank_account']);
    }

    public function test_it_needs_the_entity_settings_permissions(): void
    {
        $viewer = OfficeUserFactory::new()->withPermissions(Permission::EntitySettingsView)->create();
        $nobody = OfficeUserFactory::new()->withoutRoles()->create();

        $this->actingAs($viewer, 'office')->get(route('office.authorization.entity_settings.edit'))->assertOk();
        $this->actingAs($viewer, 'office')->patch(route('office.authorization.entity_settings.update'), $this->payload())->assertForbidden();
        $this->actingAs($nobody, 'office')->get(route('office.authorization.entity_settings.edit'))->assertForbidden();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('office.authorization.entity_settings.edit'))->assertRedirect();
    }
}
