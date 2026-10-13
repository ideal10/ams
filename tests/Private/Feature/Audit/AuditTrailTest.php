<?php

namespace Tests\Private\Feature\Audit;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Models\Concerns\AuditsChanges;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\InterestRate;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\TenantTestCase;

class AuditTrailTest extends TenantTestCase
{
    public function test_config_changes_are_logged_with_old_and_new_values_and_the_staff_causer(): void
    {
        $user = PrivateUser::factory()->create();
        $this->actingAs($user, 'private');

        $statute = Statute::create(['name' => 'Estatuto 2026', 'applies_from_year' => 2026]);
        $statute->update(['name' => 'Estatuto 2026 v2']);

        $activity = Activity::where('subject_type', Statute::class)->where('event', 'updated')->firstOrFail();

        $this->assertSame($user->id, $activity->causer_id);
        $this->assertSame('treasury', $activity->log_name);
        $this->assertSame('Estatuto 2026', $activity->attribute_changes['old']['name']);
        $this->assertSame('Estatuto 2026 v2', $activity->attribute_changes['attributes']['name']);
    }

    public function test_creation_and_deletion_are_logged(): void
    {
        $this->actingAs(PrivateUser::factory()->create(), 'private');

        $rate = InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 3, 'late_rate' => 1, 'current_rate' => 1]);
        $rate->delete();

        $events = Activity::where('subject_type', InterestRate::class)->pluck('event')->all();

        $this->assertContains('created', $events);
        $this->assertContains('deleted', $events);
    }

    public function test_writes_without_a_user_are_marked_as_system_activity(): void
    {
        $statute = Statute::create(['name' => 'Estatuto jobs', 'applies_from_year' => 2026]);

        $activity = Activity::where('subject_type', Statute::class)->where('subject_id', $statute->id)->firstOrFail();

        $this->assertNull($activity->causer_id);
        $this->assertSame('system', $activity->properties['source']);
    }

    public function test_unchanged_saves_do_not_create_activity(): void
    {
        $this->actingAs(PrivateUser::factory()->create(), 'private');
        $statute = Statute::create(['name' => 'Estatuto', 'applies_from_year' => 2026]);
        $before = Activity::count();

        $statute->update(['name' => 'Estatuto']);

        $this->assertSame($before, Activity::count());
    }

    public function test_user_audit_never_contains_password(): void
    {
        $actor = PrivateUser::factory()->create();
        $this->actingAs($actor, 'private');

        $target = PrivateUser::factory()->create();
        $target->update(['name' => 'Nuevo Nombre', 'password' => 'another-secret']);

        $activity = Activity::where('subject_type', PrivateUser::class)
            ->where('subject_id', $target->id)
            ->where('event', 'updated')
            ->firstOrFail();

        $json = json_encode($activity->attribute_changes);

        $this->assertStringContainsString('Nuevo Nombre', $json);
        $this->assertStringNotContainsString('password', $json);
        $this->assertStringNotContainsString('another-secret', $json);
    }

    public function test_property_changes_are_logged(): void
    {
        $this->actingAs(PrivateUser::factory()->create(), 'private');
        $property = PropertyFactory::new()->create();

        $property->forceFill(['cadastral_code' => 'NEW-CODE'])->save();

        $this->assertTrue(Activity::where('subject_type', $property::class)
            ->where('event', 'updated')
            ->exists());
    }

    public function test_no_audited_model_exposes_forbidden_attributes(): void
    {
        foreach (AuditCoverageTest::auditedModelClasses() as $class) {
            /** @var AuditsChanges $model */
            $model = new $class;

            $this->assertSame([], array_values(array_intersect($model->auditedAttributes(), AuditCoverageTest::FORBIDDEN)), $class);
        }
    }

    public function test_central_models_are_audited_in_the_central_database_without_secrets(): void
    {
        // Admin requests run without tenancy, so central writes hit the central database.
        tenancy()->end();

        $setting = ElectronicPaymentSetting::create([
            'tenant_id' => $this->tenantId,
            'type' => 'ecollect',
            'is_active' => true,
            'settings' => ['api_key' => 'super-secret', 'entity_code' => '1'],
        ]);
        $setting->update(['settings' => ['api_key' => 'rotated-secret', 'entity_code' => '1']]);

        $activity = DB::connection('mysql')->table('activity_log')
            ->where('subject_type', ElectronicPaymentSetting::class)
            ->where('event', 'updated')
            ->first();

        $this->assertNotNull($activity);
        $changedKeys = json_decode($activity->properties, true)['settings_changed_keys'];

        $this->assertContains('api_key', $changedKeys);
        $this->assertNotContains('entity_code', $changedKeys);
        $this->assertStringNotContainsString('secret', json_encode($activity));
    }
}
