<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Support\AdminPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MakeExistingAdminUsersSuperAdminsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_11_100300_make_existing_admin_users_super_admins.php');
    }

    public function test_existing_admin_users_become_super_admins_and_permissions_are_synced(): void
    {
        DB::table('permissions')->delete();
        $first = AdminUser::factory()->create();
        $second = AdminUser::factory()->create();
        $this->assertFalse($first->isSuperAdmin());

        $this->migration()->up();

        $this->assertTrue($first->fresh()->isSuperAdmin());
        $this->assertTrue($second->fresh()->isSuperAdmin());
        $this->assertSame(count(AdminPermissions::all()), Permission::count());
    }

    public function test_running_again_changes_nothing(): void
    {
        $admin = AdminUser::factory()->create();

        $migration = $this->migration();
        $migration->up();
        $migration->up();

        $this->assertSame(1, DB::table('model_has_roles')->where('model_id', $admin->id)->count());
    }
}
