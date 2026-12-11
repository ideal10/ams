<?php

namespace Tests\Admin\Feature;

use App\Enums\AdminRoleName;
use App\Models\AdminUser;
use App\Office\Models\OfficeUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Admin roles and permissions (spatie, guard `admin`) live in central tables
 * with the same names as the tenant ones.
 */
class AdminAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_central_database_has_the_permission_tables(): void
    {
        foreach (['permissions', 'roles', 'model_has_permissions', 'model_has_roles', 'role_has_permissions'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
    }

    public function test_a_super_admin_passes_every_check(): void
    {
        $admin = AdminUser::factory()->superAdmin()->create();

        $this->assertTrue($admin->isSuperAdmin());
        $this->assertTrue($admin->can('services.delete'));
        $this->assertTrue($admin->can('any-ability-at-all'));
        $this->assertTrue(Gate::forUser($admin)->allows('audit-logs.view'));
        $this->assertTrue($admin->canChangeOwnUsername());
        $this->assertSame(AdminRoleName::SuperAdmin->value, $admin->roleName());
    }

    public function test_other_admins_only_get_what_their_role_grants(): void
    {
        $admin = AdminUser::factory()->withPermissions('services.view')->create();

        $this->assertFalse($admin->isSuperAdmin());
        $this->assertTrue($admin->can('services.view'));
        $this->assertFalse($admin->can('services.delete'));
        $this->assertFalse($admin->can('any-ability-at-all'));
        $this->assertFalse($admin->canChangeOwnUsername());
        $this->assertStringStartsWith('Rol ', $admin->roleName());
    }

    public function test_an_admin_without_a_role_can_do_nothing(): void
    {
        $admin = AdminUser::factory()->create();

        $this->assertFalse($admin->isSuperAdmin());
        $this->assertFalse($admin->can('services.view'));
        $this->assertNull($admin->roleName());
    }

    public function test_admin_roles_use_the_admin_guard_and_the_admin_user_alias(): void
    {
        $admin = AdminUser::factory()->withRole('Editor')->create();

        $this->assertSame(AdminRoleName::GUARD, Role::findByName('Editor', AdminRoleName::GUARD)->guard_name);
        $this->assertSame('admin_user', DB::table('model_has_roles')->where('model_id', $admin->id)->value('model_type'));
    }

    public function test_an_office_super_admin_role_name_means_nothing_to_admin_users(): void
    {
        $admin = AdminUser::factory()->withRole('super_admin')->create();

        $this->assertFalse($admin->isSuperAdmin());
        $this->assertFalse($admin->can('services.view'));
    }

    public function test_an_office_user_without_roles_is_not_let_through_by_the_admin_branch(): void
    {
        $this->assertFalse(Gate::forUser(new OfficeUser)->allows('services.view'));
    }
}
