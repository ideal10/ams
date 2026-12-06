<?php

namespace Tests\Private\Feature;

use App\Private\Models\Authorization\Role;
use App\Private\Models\PrivateUser;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;
use Tests\TenantTestCase;

class ConvertMorphTypesToAliasesMigrationTest extends TenantTestCase
{
    private const string LEGACY_PRIVATE_USER = 'App\\Private\\Models\\PrivateUser';

    private function migration(): object
    {
        return require database_path('migrations/tenant/2026_12_06_052031_convert_morph_types_to_aliases.php');
    }

    private function seedLegacyRows(): PrivateUser
    {
        $user = PrivateUser::factory()->create();
        $user->assignRole(Role::create(['name' => 'legacy', 'guard_name' => 'private']));
        $user->createToken('legacy');

        DB::table('activity_log')->delete();
        activity()->performedOn($user)->causedBy($user)->log('legacy');

        DB::table('model_has_roles')->update(['model_type' => self::LEGACY_PRIVATE_USER]);
        DB::table('personal_access_tokens')->update(['tokenable_type' => self::LEGACY_PRIVATE_USER]);
        DB::table('activity_log')->update(['subject_type' => self::LEGACY_PRIVATE_USER, 'causer_type' => self::LEGACY_PRIVATE_USER]);

        return $user;
    }

    public function test_up_replaces_tenant_class_names_with_aliases(): void
    {
        $user = $this->seedLegacyRows();

        $this->migration()->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertSame('office_user', DB::table('model_has_roles')->value('model_type'));
        $this->assertSame('office_user', DB::table('personal_access_tokens')->value('tokenable_type'));
        $activity = Activity::sole();
        $this->assertSame('office_user', $activity->subject_type);
        $this->assertSame('office_user', $activity->causer_type);
        $this->assertTrue($activity->subject->is($user));
        $this->assertTrue($user->fresh()->hasRole('legacy'));
    }

    public function test_up_leaves_unknown_types_untouched(): void
    {
        $this->seedLegacyRows();
        DB::table('activity_log')->update(['subject_type' => 'App\\Models\\Unknown']);

        $this->migration()->up();

        $this->assertSame('App\\Models\\Unknown', DB::table('activity_log')->value('subject_type'));
    }

    public function test_down_restores_the_class_names(): void
    {
        $this->seedLegacyRows();

        $migration = $this->migration();
        $migration->up();
        $migration->down();

        $this->assertSame(self::LEGACY_PRIVATE_USER, DB::table('model_has_roles')->value('model_type'));
        $this->assertSame(self::LEGACY_PRIVATE_USER, DB::table('personal_access_tokens')->value('tokenable_type'));
        $this->assertSame(self::LEGACY_PRIVATE_USER, DB::table('activity_log')->value('subject_type'));
        $this->assertSame(self::LEGACY_PRIVATE_USER, DB::table('activity_log')->value('causer_type'));
    }
}
