<?php

namespace Tests\Admin\Feature;

use App\Admin\Models\AdminUser;
use Database\Factories\Admin\Models\AdminUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ConvertMorphTypesToAliasesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string LEGACY_ADMIN_USER = 'App\\Admin\\Models\\AdminUser';

    private const string LEGACY_PRINCIPAL = 'App\\Models\\FinancieroServicePrincipal';

    private function migration(): object
    {
        return require database_path('migrations/2026_12_06_052031_convert_morph_types_to_aliases.php');
    }

    private function seedLegacyRows(): AdminUser
    {
        $admin = AdminUserFactory::new()->create();

        DB::table('activity_log')->delete();
        activity()->performedOn($admin)->causedBy($admin)->log('legacy');
        DB::table('activity_log')->update(['subject_type' => self::LEGACY_ADMIN_USER, 'causer_type' => self::LEGACY_ADMIN_USER]);

        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => self::LEGACY_PRINCIPAL,
            'tokenable_id' => 1,
            'name' => 'legacy',
            'token' => str_repeat('a', 64),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $admin;
    }

    public function test_up_replaces_central_class_names_with_aliases(): void
    {
        $admin = $this->seedLegacyRows();

        $this->migration()->up();

        $activity = Activity::sole();
        $this->assertSame('admin_user', $activity->subject_type);
        $this->assertSame('admin_user', $activity->causer_type);
        $this->assertTrue($activity->subject->is($admin));
        $this->assertSame('financiero_service_principal', DB::table('personal_access_tokens')->value('tokenable_type'));
    }

    public function test_down_restores_the_class_names(): void
    {
        $this->seedLegacyRows();

        $migration = $this->migration();
        $migration->up();
        $migration->down();

        $this->assertSame(self::LEGACY_ADMIN_USER, DB::table('activity_log')->value('subject_type'));
        $this->assertSame(self::LEGACY_ADMIN_USER, DB::table('activity_log')->value('causer_type'));
        $this->assertSame(self::LEGACY_PRINCIPAL, DB::table('personal_access_tokens')->value('tokenable_type'));
    }
}
