<?php

namespace Tests\Office\Unit;

use App\Enums\TenantFeature;
use App\Office\Models\EntitySetting;
use Database\Factories\Office\Models\EntitySettingFactory;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Activitylog\Models\Activity;
use Tests\TenantTestCase;

class EntitySettingTest extends TenantTestCase
{
    public function test_stored_is_an_unsaved_empty_row_when_the_tenant_has_none(): void
    {
        EntitySetting::query()->delete();

        $settings = EntitySetting::stored();

        $this->assertFalse($settings->exists);
        $this->assertNull($settings->bank_account);
    }

    public function test_stored_returns_the_oldest_row(): void
    {
        EntitySetting::query()->delete();
        $first = EntitySettingFactory::new()->create(['entity' => 'Municipio de Prueba']);
        EntitySettingFactory::new()->create(['entity' => 'Otra']);

        $this->assertTrue(EntitySetting::stored()->is($first));
        $this->assertSame('Municipio de Prueba', EntitySetting::stored()->entity);
    }

    public function test_current_reads_the_central_row_while_tenant_settings_is_off(): void
    {
        EntitySetting::stored()->forceFill(['bank_account' => 'tenant-copy'])->saveQuietly();
        $this->tenant->forceFill(['bank_account' => 'central-copy']);

        $this->assertSame('central-copy', EntitySetting::current()->bank_account);
        $this->assertFalse(EntitySetting::current()->exists);
    }

    public function test_current_reads_the_tenant_row_once_tenant_settings_is_on(): void
    {
        $this->enableTenantFeatures(TenantFeature::TenantSettings);
        EntitySetting::stored()->forceFill(['bank_account' => 'tenant-copy'])->saveQuietly();
        $this->tenant->forceFill(['bank_account' => 'central-copy']);

        $this->assertSame('tenant-copy', EntitySetting::current()->bank_account);
        $this->assertTrue(EntitySetting::current()->exists);
    }

    public function test_the_central_copy_cannot_be_saved(): void
    {
        $this->expectException(LogicException::class);

        EntitySetting::current()->fill(['bank_account' => '1'])->save();
    }

    public function test_write_saves_both_copies(): void
    {
        EntitySetting::write(['bank_account' => '555', 'payroll_operator' => 'SOI']);

        $this->assertSame('555', EntitySetting::stored()->bank_account);
        $this->assertSame('555', $this->centralTenantRow()->bank_account);
        $this->assertSame('SOI', $this->centralTenantRow()->payroll_operator);
        $this->assertSame('555', tenant()->bank_account);
    }

    public function test_write_creates_the_row_and_copies_it_centrally_for_a_tenant_without_one(): void
    {
        EntitySetting::query()->delete();

        EntitySetting::write(['entity' => 'Municipio Nuevo']);

        $this->assertSame(1, EntitySetting::count());
        $this->assertSame('Municipio Nuevo', $this->centralTenantRow()->entity);
    }

    public function test_a_central_edit_is_copied_into_the_tenant_row(): void
    {
        $this->tenant->update(['bank_account' => '777', 'slogan' => 'Desde Admin']);

        $this->assertSame('777', EntitySetting::stored()->bank_account);
        $this->assertSame('Desde Admin', EntitySetting::stored()->slogan);
    }

    private function centralTenantRow(): object
    {
        return DB::connection(config('tenancy.database.central_connection'))->table('tenants')->where('id', $this->tenant->id)->first();
    }

    public function test_it_has_a_morph_alias(): void
    {
        $this->assertSame(EntitySetting::class, Relation::getMorphedModel('entity_setting'));
        $this->assertSame('entity_setting', (new EntitySetting)->getMorphClass());
    }

    public function test_changes_are_audited_in_the_settings_log(): void
    {
        $settings = EntitySettingFactory::new()->create(['bank_account' => '111']);

        $settings->update(['bank_account' => '222']);

        $activity = Activity::query()->where('subject_type', 'entity_setting')->where('event', 'updated')->latest('id')->first();

        $this->assertNotNull($activity);
        $this->assertSame('settings', $activity->log_name);
        $this->assertSame('222', $activity->attribute_changes['attributes']['bank_account']);
    }

    public function test_the_public_attributes_leave_out_the_private_ones(): void
    {
        $this->assertNotContains('bank_account', EntitySetting::PUBLIC_ATTRIBUTES);
        $this->assertNotContains('payroll_operator', EntitySetting::PUBLIC_ATTRIBUTES);
        $this->assertNotContains('persuasive_invoice_template', EntitySetting::PUBLIC_ATTRIBUTES);
    }

    public function test_a_blank_factory_state_leaves_every_value_empty(): void
    {
        $settings = EntitySettingFactory::new()->blank()->create();

        $this->assertNull($settings->entity);
        $this->assertNull($settings->bank_account);
    }
}
