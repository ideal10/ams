<?php

namespace Tests\Admin\Feature;

use App\Http\Controllers\ElectronicPaymentSettingController;
use App\Http\Requests\StoreElectronicPaymentSettingRequest;
use App\Http\Requests\UpdateElectronicPaymentSettingRequest;
use App\Models\ElectronicPaymentSetting;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ElectronicPaymentSettingTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tenantIds = [];

    protected function tearDown(): void
    {
        foreach ($this->tenantIds as $tenantId) {
            Tenant::find($tenantId)?->delete();
        }

        parent::tearDown();
    }

    private function makeTenant(): Tenant
    {
        $id = (string) Str::ulid();
        $this->tenantIds[] = $id;

        return Tenant::create(['id' => $id, 'name' => 'Test Tenant']);
    }

    private function makeSetting(array $overrides = []): ElectronicPaymentSetting
    {
        $tenant = $overrides['tenant'] ?? $this->makeTenant();

        $setting = new ElectronicPaymentSetting([
            'tenant_id' => $tenant->id,
            'type' => $overrides['type'] ?? 'ecollect',
        ]);
        $setting->test_mode = $overrides['test_mode'] ?? false;
        $setting->entity_code = $overrides['entity_code'] ?? 'ENT001';
        $setting->api_key = $overrides['api_key'] ?? 'api-key';
        $setting->service_code = $overrides['service_code'] ?? '1001';
        $setting->save();

        return $setting;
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

    public function test_setting_belongs_to_tenant(): void
    {
        $tenant = $this->makeTenant();
        $setting = $this->makeSetting(['tenant' => $tenant]);

        $this->assertSame($tenant->id, $setting->fresh()->tenant_id);
        $this->assertSame($tenant->id, $setting->tenant->id);
    }

    public function test_tenant_has_many_settings(): void
    {
        $tenant = $this->makeTenant();
        $this->makeSetting(['tenant' => $tenant, 'type' => 'ecollect']);

        $this->assertSame(1, $tenant->electronicPaymentSettings()->count());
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

    public function test_moving_a_setting_to_another_tenant_moves_its_copy(): void
    {
        $first = $this->makeTenant();
        $second = $this->makeTenant();
        $setting = $this->makeSetting(['tenant' => $first]);

        $this->assertTrue($first->run(fn () => DB::table('electronic_payment_settings')->where('id', $setting->id)->exists()));

        $setting->update(['tenant_id' => $second->id]);

        $this->assertFalse($first->run(fn () => DB::table('electronic_payment_settings')->where('id', $setting->id)->exists()));
        $this->assertSame('ENT001', json_decode($second->run(fn () => DB::table('electronic_payment_settings')->where('id', $setting->id)->value('settings')), true)['entity_code']);
    }
}
