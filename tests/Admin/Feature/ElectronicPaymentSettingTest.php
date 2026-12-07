<?php

namespace Tests\Admin\Feature;

use App\Http\Controllers\ElectronicPaymentSettingController;
use App\Http\Requests\StoreElectronicPaymentSettingRequest;
use App\Http\Requests\UpdateElectronicPaymentSettingRequest;
use App\Models\AdminUser;
use App\Models\Tenant;
use App\Office\Models\Treasury\ElectronicPaymentSetting;
use Illuminate\Support\Str;
use Tests\TenantTestCase;

/**
 * The payment settings live in each tenant's database, so these tests use a
 * provisioned tenant and switch to the central context for the Admin pages.
 */
class ElectronicPaymentSettingTest extends TenantTestCase
{
    private function makeSetting(array $overrides = []): ElectronicPaymentSetting
    {
        $setting = new ElectronicPaymentSetting([
            'type' => $overrides['type'] ?? 'ecollect',
        ]);
        $setting->test_mode = $overrides['test_mode'] ?? false;
        $setting->entity_code = $overrides['entity_code'] ?? 'ENT001';
        $setting->api_key = $overrides['api_key'] ?? 'api-key';
        $setting->service_code = $overrides['service_code'] ?? '1001';
        $setting->save();

        return $setting;
    }

    /**
     * Admin pages run on a central domain, outside any tenant.
     */
    private function actAsAdmin(): void
    {
        tenancy()->end();
        $this->app['url']->forceRootUrl('http://localhost');
        $this->actingAs(AdminUser::factory()->create(), 'admin');
    }

    public function test_routes_are_registered(): void
    {
        $this->assertRouteUses('admin.electronic-payment-settings.index', ElectronicPaymentSettingController::class.'@index');
        $this->assertRouteUses('admin.electronic-payment-settings.create', ElectronicPaymentSettingController::class.'@create');
        $this->assertRouteUses('admin.electronic-payment-settings.store', ElectronicPaymentSettingController::class.'@store');
        $this->assertRouteUses('admin.electronic-payment-settings.edit', ElectronicPaymentSettingController::class.'@edit');
        $this->assertRouteUses('admin.electronic-payment-settings.update', ElectronicPaymentSettingController::class.'@update');
        $this->assertRouteUses('admin.electronic-payment-settings.destroy', ElectronicPaymentSettingController::class.'@destroy');
    }

    public function test_existing_settings_are_addressed_through_their_tenant(): void
    {
        $this->assertStringContainsString('tenants/{tenant}/electronic-payment-settings/{setting}', $this->routeByName('admin.electronic-payment-settings.edit')->uri());
    }

    public function test_the_setting_has_no_tenant_key_in_the_tenant_database(): void
    {
        $setting = $this->makeSetting();

        $this->assertArrayNotHasKey('tenant_id', $setting->fresh()->getAttributes());
    }

    public function test_guests_cannot_reach_the_pages(): void
    {
        tenancy()->end();
        $this->app['url']->forceRootUrl('http://localhost');

        $this->get(route('admin.electronic-payment-settings.index'))->assertRedirect();
        $this->get(route('admin.electronic-payment-settings.edit', ['tenant' => $this->tenant, 'setting' => 1]))->assertRedirect();
    }

    public function test_index_lists_the_settings_of_every_tenant_with_its_name(): void
    {
        $setting = $this->makeSetting(['entity_code' => 'LISTED']);
        $this->actAsAdmin();

        $this->get(route('admin.electronic-payment-settings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('electronic-payment-settings/Index')
                ->has('settings', 1)
                ->where('settings.0.id', $setting->id)
                ->where('settings.0.tenant_id', $this->tenant->id)
                ->where('settings.0.tenant.name', $this->tenant->name)
                ->where('settings.0.entity_code', 'LISTED')
                ->where('unreachableTenants', []));
    }

    public function test_index_reports_a_tenant_whose_database_cannot_be_read(): void
    {
        $missing = (string) Str::ulid();
        $this->tenant->getConnection()->table('tenants')->insert(['id' => $missing, 'name' => 'Sin base de datos', 'is_active' => true]);
        $this->makeSetting();
        $this->actAsAdmin();

        $this->get(route('admin.electronic-payment-settings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('settings', 1)
                ->where('unreachableTenants.0.id', $missing));

        $this->tenant->getConnection()->table('tenants')->where('id', $missing)->delete();
    }

    public function test_store_creates_the_setting_inside_the_chosen_tenant(): void
    {
        $this->actAsAdmin();

        $this->post(route('admin.electronic-payment-settings.store'), [
            'tenant_id' => $this->tenant->id,
            'type' => 'ecollect',
            'is_active' => true,
            'test_mode' => true,
            'entity_code' => 'E1',
            'api_key' => 'K1',
            'service_code' => '1001',
        ])->assertRedirect(route('admin.electronic-payment-settings.index'));

        tenancy()->initialize($this->tenant);
        $setting = ElectronicPaymentSetting::sole();

        $this->assertSame('ecollect', $setting->type);
        $this->assertTrue($setting->test_mode);
        $this->assertSame('E1', $setting->entity_code);
    }

    public function test_store_requires_an_existing_tenant(): void
    {
        $this->actAsAdmin();

        $this->post(route('admin.electronic-payment-settings.store'), ['tenant_id' => (string) Str::ulid(), 'type' => 'ecollect'])
            ->assertSessionHasErrors('tenant_id');
    }

    public function test_edit_renders_the_setting_with_its_tenant(): void
    {
        $setting = $this->makeSetting(['entity_code' => 'EDIT']);
        $this->actAsAdmin();

        $this->get(route('admin.electronic-payment-settings.edit', ['tenant' => $this->tenant, 'setting' => $setting->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('electronic-payment-settings/Edit')
                ->where('setting.id', $setting->id)
                ->where('setting.entity_code', 'EDIT')
                ->where('setting.tenant.id', $this->tenant->id));
    }

    public function test_edit_of_a_setting_the_tenant_does_not_have_is_not_found(): void
    {
        $this->actAsAdmin();

        $this->get(route('admin.electronic-payment-settings.edit', ['tenant' => $this->tenant, 'setting' => 999]))->assertNotFound();
    }

    public function test_update_changes_the_setting_inside_its_tenant(): void
    {
        $setting = $this->makeSetting(['entity_code' => 'OLD']);
        $this->actAsAdmin();

        $this->put(route('admin.electronic-payment-settings.update', ['tenant' => $this->tenant, 'setting' => $setting->id]), [
            'type' => 'ecollect',
            'is_active' => false,
            'entity_code' => 'NEW',
            'api_key' => 'K2',
            'service_code' => '1002',
        ])->assertRedirect(route('admin.electronic-payment-settings.index'));

        tenancy()->initialize($this->tenant);
        $fresh = $setting->fresh();

        $this->assertSame('NEW', $fresh->entity_code);
        $this->assertFalse($fresh->is_active);
    }

    public function test_destroy_soft_deletes_the_setting_inside_its_tenant(): void
    {
        $setting = $this->makeSetting();
        $this->actAsAdmin();

        $this->delete(route('admin.electronic-payment-settings.destroy', ['tenant' => $this->tenant, 'setting' => $setting->id]))->assertRedirect();

        tenancy()->initialize($this->tenant);
        $this->assertSame(0, ElectronicPaymentSetting::count());
        $this->assertSame(1, ElectronicPaymentSetting::withTrashed()->count());
    }

    public function test_settings_bag_persists_and_reads_nested_fields(): void
    {
        $this->makeSetting(['entity_code' => 'ENTITY', 'api_key' => 'KEY', 'service_code' => '42']);

        $fresh = ElectronicPaymentSetting::first();
        $this->assertSame('ENTITY', $fresh->entity_code);
        $this->assertSame('KEY', $fresh->api_key);
        $this->assertSame('42', $fresh->service_code);
    }

    public function test_update_persists_changes_in_settings_bag(): void
    {
        $setting = $this->makeSetting(['entity_code' => 'OLD', 'api_key' => 'old-key']);

        $setting->entity_code = 'NEW';
        $setting->api_key = 'new-key';
        $setting->save();

        $fresh = ElectronicPaymentSetting::first();
        $this->assertSame('NEW', $fresh->entity_code);
        $this->assertSame('new-key', $fresh->api_key);
    }

    public function test_soft_delete_hides_from_default_query(): void
    {
        $setting = $this->makeSetting();
        $setting->delete();

        $this->assertSame(0, ElectronicPaymentSetting::count());
        $this->assertSame(1, ElectronicPaymentSetting::withTrashed()->count());
    }

    public function test_controller_flattens_settings_into_top_level_keys(): void
    {
        $setting = $this->makeSetting(['entity_code' => 'FLAT']);

        $flattened = array_merge($setting->toArray(), $setting->settings ?? []);

        $this->assertArrayHasKey('entity_code', $flattened);
        $this->assertSame('FLAT', $flattened['entity_code']);
    }

    public function test_ica_service_code_is_optional_and_persists_in_the_settings_bag(): void
    {
        $setting = $this->makeSetting();

        $this->assertNull($setting->fresh()->ica_service_code);

        $setting->ica_service_code = '2002';
        $setting->save();

        $this->assertSame('2002', ElectronicPaymentSetting::first()->ica_service_code);
    }

    public function test_requests_accept_a_blank_ica_service_code(): void
    {
        foreach ([new StoreElectronicPaymentSettingRequest, new UpdateElectronicPaymentSettingRequest] as $request) {
            $rules = ['ica_service_code' => $request->rules()['ica_service_code']];

            $this->assertTrue(validator(['ica_service_code' => null], $rules)->passes());
            $this->assertTrue(validator(['ica_service_code' => '2002'], $rules)->passes());
        }
    }

    public function test_service_codes_default_to_ecollects_and_can_be_overridden(): void
    {
        $setting = $this->makeSetting();

        $this->assertSame('01', $setting->propertyTaxServiceCode());
        $this->assertSame('02', $setting->icaServiceCode());

        $setting->property_tax_service_code = '11';
        $setting->ica_service_code = '12';

        $this->assertSame('11', $setting->propertyTaxServiceCode());
        $this->assertSame('12', $setting->icaServiceCode());
    }

    public function test_the_property_tax_service_code_must_be_two_digits_because_it_goes_in_the_barcode(): void
    {
        foreach ([new StoreElectronicPaymentSettingRequest, new UpdateElectronicPaymentSettingRequest] as $request) {
            $rules = ['property_tax_service_code' => $request->rules()['property_tax_service_code']];

            $this->assertTrue(validator(['property_tax_service_code' => null], $rules)->passes());
            $this->assertTrue(validator(['property_tax_service_code' => '01'], $rules)->passes());
            $this->assertFalse(validator(['property_tax_service_code' => '1'], $rules)->passes());
            $this->assertFalse(validator(['property_tax_service_code' => '123'], $rules)->passes());
        }
    }

    public function test_the_other_collections_service_code_defaults_to_03_and_can_be_overridden(): void
    {
        $setting = $this->makeSetting();

        $this->assertSame('03', $setting->otherCollectionsServiceCode());

        $setting->other_collections_service_code = '13';

        $this->assertSame('13', $setting->otherCollectionsServiceCode());
    }

    public function test_the_other_collections_service_code_must_be_two_digits_because_it_goes_in_the_barcode(): void
    {
        foreach ([new StoreElectronicPaymentSettingRequest, new UpdateElectronicPaymentSettingRequest] as $request) {
            $rules = ['other_collections_service_code' => $request->rules()['other_collections_service_code']];

            $this->assertTrue(validator(['other_collections_service_code' => null], $rules)->passes());
            $this->assertTrue(validator(['other_collections_service_code' => '03'], $rules)->passes());
            $this->assertFalse(validator(['other_collections_service_code' => '3'], $rules)->passes());
            $this->assertFalse(validator(['other_collections_service_code' => '123'], $rules)->passes());
        }
    }
}
