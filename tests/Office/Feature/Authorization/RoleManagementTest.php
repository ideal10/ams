<?php

namespace Tests\Office\Feature\Authorization;

use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\Authorization\Role;
use App\Office\Models\OfficeUser;
use Spatie\Activitylog\Models\Activity;
use Tests\TenantTestCase;

class RoleManagementTest extends TenantTestCase
{
    private function admin(): OfficeUser
    {
        return OfficeUser::factory()->create();
    }

    public function test_role_screens_require_the_roles_permissions(): void
    {
        $viewer = OfficeUser::factory()->withPermissions(Permission::RolesView)->create();

        $this->actingAs($viewer, 'office')->get(route('office.authorization.roles.index'))->assertOk();
        $this->get(route('office.authorization.roles.create'))->assertForbidden();
        $this->post(route('office.authorization.roles.store'), ['name' => 'x'])->assertForbidden();
    }

    public function test_shared_creatable_routes_only_list_the_create_pages_the_user_may_open(): void
    {
        $viewer = OfficeUser::factory()->withPermissions(Permission::RolesView)->create();

        $this->actingAs($viewer, 'office')
            ->get(route('office.authorization.roles.index'))
            ->assertInertia(fn ($page) => $page
                ->where('auth.creatableRoutes', fn ($routes) => ! collect($routes)->contains('office.authorization.roles.create'))
            );

        $this->actingAs($this->admin(), 'office')
            ->get(route('office.authorization.roles.index'))
            ->assertInertia(fn ($page) => $page
                ->where('auth.creatableRoutes', fn ($routes) => collect($routes)->contains('office.authorization.roles.create'))
            );
    }

    public function test_index_lists_roles_with_counts_and_labels(): void
    {
        $this->actingAs($this->admin(), 'office')
            ->get(route('office.authorization.roles.index'))
            ->assertInertia(fn ($page) => $page
                ->component('authorization/roles/Index')
                ->has('roles', count(RoleName::cases()))
                ->where('roles.0.label', fn ($label) => is_string($label))
            );
    }

    public function test_create_page_exposes_the_permission_matrix(): void
    {
        $this->actingAs($this->admin(), 'office')
            ->get(route('office.authorization.roles.create'))
            ->assertInertia(fn ($page) => $page
                ->component('authorization/roles/Create')
                ->has('permissionGroups', 4)
                ->where('permissionGroups.0.module', 'treasury')
            );
    }

    public function test_store_creates_a_role_with_permissions_and_logs_it(): void
    {
        $this->actingAs($this->admin(), 'office')
            ->post(route('office.authorization.roles.store'), [
                'name' => 'cashier',
                'permissions' => [Permission::InvoicesView->value, Permission::InvoicesDownload->value],
            ])
            ->assertRedirect(route('office.authorization.roles.index'));

        $role = Role::findByName('cashier', 'office');

        $this->assertEqualsCanonicalizing(
            [Permission::InvoicesView->value, Permission::InvoicesDownload->value],
            $role->permissions->pluck('name')->all(),
        );
        $this->assertTrue(Activity::where('subject_type', (new Role)->getMorphClass())->where('event', 'permissions_attached')->exists());
    }

    public function test_store_rejects_unknown_permissions_and_duplicate_names(): void
    {
        $this->actingAs($this->admin(), 'office');

        $this->post(route('office.authorization.roles.store'), ['name' => 'x', 'permissions' => ['made.up.permission']])
            ->assertSessionHasErrors('permissions.0');
        $this->post(route('office.authorization.roles.store'), ['name' => RoleName::Auditor->value])
            ->assertSessionHasErrors('name');
    }

    public function test_update_syncs_permissions_and_keeps_built_in_names(): void
    {
        $this->actingAs($this->admin(), 'office');
        $role = Role::findByName(RoleName::Auditor->value, 'office');

        $this->put(route('office.authorization.roles.update', $role), [
            'name' => 'renamed',
            'permissions' => [Permission::InvoicesView->value],
        ])->assertRedirect();

        $role->refresh();

        $this->assertSame(RoleName::Auditor->value, $role->name);
        $this->assertSame([Permission::InvoicesView->value], $role->permissions->pluck('name')->all());
    }

    public function test_super_admin_role_cannot_be_edited_or_deleted(): void
    {
        $this->actingAs($this->admin(), 'office');
        $role = Role::findByName(RoleName::SuperAdmin->value, 'office');

        $this->get(route('office.authorization.roles.edit', $role))->assertForbidden();
        $this->put(route('office.authorization.roles.update', $role), ['name' => 'x'])->assertForbidden();
        $this->delete(route('office.authorization.roles.destroy', $role))->assertForbidden();
    }

    public function test_built_in_and_assigned_roles_cannot_be_deleted_but_unused_custom_ones_can(): void
    {
        $this->actingAs($this->admin(), 'office');

        $this->delete(route('office.authorization.roles.destroy', Role::findByName(RoleName::Auditor->value, 'office')))
            ->assertSessionHasErrors('role');

        $custom = Role::create(['name' => 'custom', 'guard_name' => 'office']);
        OfficeUser::factory()->withRole(RoleName::Auditor)->create()->assignRole($custom);

        $this->delete(route('office.authorization.roles.destroy', $custom))->assertSessionHasErrors('role');

        $unused = Role::create(['name' => 'unused', 'guard_name' => 'office']);
        $this->delete(route('office.authorization.roles.destroy', $unused))->assertRedirect();
        $this->assertDatabaseMissing('roles', ['name' => 'unused']);
    }

    public function test_edit_page_includes_current_permissions(): void
    {
        $this->actingAs($this->admin(), 'office');
        $role = Role::findByName(RoleName::BillingClerk->value, 'office');

        $this->get(route('office.authorization.roles.edit', $role))
            ->assertInertia(fn ($page) => $page
                ->component('authorization/roles/Edit')
                ->where('role.name', RoleName::BillingClerk->value)
                ->has('role.permissions')
            );
    }
}
