<?php

namespace Tests\Office\Unit;

use App\Office\Models\EntitySetting;
use Database\Factories\Office\Models\EntitySettingFactory;
use Illuminate\Database\Eloquent\Relations\Relation;
use Spatie\Activitylog\Models\Activity;
use Tests\TenantTestCase;

class EntitySettingTest extends TenantTestCase
{
    public function test_current_is_an_unsaved_empty_row_when_the_tenant_has_none(): void
    {
        EntitySetting::query()->delete();

        $settings = EntitySetting::current();

        $this->assertFalse($settings->exists);
        $this->assertNull($settings->bank_account);
    }

    public function test_current_returns_the_oldest_row(): void
    {
        EntitySetting::query()->delete();
        $first = EntitySettingFactory::new()->create(['entity' => 'Municipio de Prueba']);
        EntitySettingFactory::new()->create(['entity' => 'Otra']);

        $this->assertTrue(EntitySetting::current()->is($first));
        $this->assertSame('Municipio de Prueba', EntitySetting::current()->entity);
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
