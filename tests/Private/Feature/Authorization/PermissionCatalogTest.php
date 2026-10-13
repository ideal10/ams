<?php

namespace Tests\Private\Feature\Authorization;

use App\Private\Authorization\PermissionCatalogSynchronizer;
use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Models\Authorization\Permission as PermissionModel;
use App\Private\Models\Authorization\Role;
use App\Private\Models\PrivateUser;
use Illuminate\Support\Facades\Gate;
use Tests\TenantTestCase;

class PermissionCatalogTest extends TenantTestCase
{
    public function test_tenant_migration_seeds_catalog_and_default_roles(): void
    {
        $this->assertSame(
            count(Permission::cases()),
            PermissionModel::where('guard_name', 'private')->count(),
        );

        foreach (RoleName::cases() as $roleName) {
            $this->assertTrue(Role::where('name', $roleName->value)->where('guard_name', 'private')->exists());
        }
    }

    public function test_sync_is_idempotent_and_keeps_tenant_edits(): void
    {
        $role = Role::findByName(RoleName::BillingClerk->value, 'private');
        $role->revokePermissionTo(Permission::InvoicesCreate->value);

        (new PermissionCatalogSynchronizer)->sync();
        (new PermissionCatalogSynchronizer)->sync();

        $this->assertSame(count(Permission::cases()), PermissionModel::count());
        $this->assertSame(count(RoleName::cases()), Role::count());
        $this->assertFalse(Role::findByName(RoleName::BillingClerk->value, 'private')
            ->hasPermissionTo(Permission::InvoicesCreate->value));
    }

    public function test_permission_values_are_unique_and_follow_naming_convention(): void
    {
        $values = Permission::values();

        $this->assertSame($values, array_values(array_unique($values)));

        foreach ($values as $value) {
            $this->assertMatchesRegularExpression('/^[a-z_]+\.[a-z_]+\.[a-z_]+$/', $value);
        }
    }

    public function test_super_admin_passes_every_check_without_attached_permissions(): void
    {
        $user = PrivateUser::factory()->create();

        $this->assertTrue($user->hasRole(RoleName::SuperAdmin->value));
        $this->assertTrue(Gate::forUser($user)->allows(Permission::RolesManage->value));
    }

    public function test_user_without_roles_has_no_permissions(): void
    {
        $user = PrivateUser::factory()->withoutRoles()->create();

        $this->assertFalse($user->can(Permission::InvoicesView->value));
    }

    public function test_user_with_role_gets_only_that_roles_permissions(): void
    {
        $user = PrivateUser::factory()->withRole(RoleName::BillingClerk)->create();

        $this->assertTrue($user->can(Permission::InvoicesCreate->value));
        $this->assertFalse($user->can(Permission::InvoicesDelete->value));
        $this->assertFalse($user->can(Permission::RolesManage->value));
    }

    public function test_every_permission_has_a_spanish_label(): void
    {
        foreach (Permission::cases() as $permission) {
            $this->assertStringNotContainsString('private.authorization', $permission->label(), $permission->value);
        }
    }
}
