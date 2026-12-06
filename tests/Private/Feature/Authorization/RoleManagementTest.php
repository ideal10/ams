<?php

namespace Tests\Private\Feature\Authorization;

use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Models\Authorization\Role;
use App\Private\Models\PrivateUser;
use Spatie\Activitylog\Models\Activity;
use Tests\TenantTestCase;

class RoleManagementTest extends TenantTestCase
{
    private function admin(): PrivateUser
    {
        return PrivateUser::factory()->create();
    }

    public function test_role_screens_require_the_roles_permissions(): void
    {
        $viewer = PrivateUser::factory()->withPermissions(Permission::RolesView)->create();

        $this->actingAs($viewer, 'private')->get(route('private.authorization.roles.index'))->assertOk();
        $this->get(route('private.authorization.roles.create'))->assertForbidden();
        $this->post(route('private.authorization.roles.store'), ['name' => 'x'])->assertForbidden();
    }

    public function test_index_lists_roles_with_counts_and_labels(): void
    {
        $this->actingAs($this->admin(), 'private')
            ->get(route('private.authorization.roles.index'))
            ->assertInertia(fn ($page) => $page
                ->component('authorization/roles/Index')
                ->has('roles', count(RoleName::cases()))
                ->where('roles.0.label', fn ($label) => is_string($label))
            );
    }

    public function test_create_page_exposes_the_permission_matrix(): void
    {
        $this->actingAs($this->admin(), 'private')
            ->get(route('private.authorization.roles.create'))
            ->assertInertia(fn ($page) => $page
                ->component('authorization/roles/Create')
                ->has('permissionGroups', 4)
                ->where('permissionGroups.0.module', 'treasury')
            );
    }

    public function test_store_creates_a_role_with_permissions_and_logs_it(): void
    {
        $this->actingAs($this->admin(), 'private')
            ->post(route('private.authorization.roles.store'), [
                'name' => 'cashier',
                'permissions' => [Permission::InvoicesView->value, Permission::InvoicesDownload->value],
            ])
            ->assertRedirect(route('private.authorization.roles.index'));

        $role = Role::findByName('cashier', 'private');

        $this->assertEqualsCanonicalizing(
            [Permission::InvoicesView->value, Permission::InvoicesDownload->value],
            $role->permissions->pluck('name')->all(),
        );
        $this->assertTrue(Activity::where('subject_type', (new Role)->getMorphClass())->where('event', 'permissions_attached')->exists());
    }

    public function test_store_rejects_unknown_permissions_and_duplicate_names(): void
    {
        $this->actingAs($this->admin(), 'private');

        $this->post(route('private.authorization.roles.store'), ['name' => 'x', 'permissions' => ['made.up.permission']])
            ->assertSessionHasErrors('permissions.0');
        $this->post(route('private.authorization.roles.store'), ['name' => RoleName::Auditor->value])
            ->assertSessionHasErrors('name');
    }

    public function test_update_syncs_permissions_and_keeps_built_in_names(): void
    {
        $this->actingAs($this->admin(), 'private');
        $role = Role::findByName(RoleName::Auditor->value, 'private');

        $this->put(route('private.authorization.roles.update', $role), [
            'name' => 'renamed',
            'permissions' => [Permission::InvoicesView->value],
        ])->assertRedirect();

        $role->refresh();

        $this->assertSame(RoleName::Auditor->value, $role->name);
        $this->assertSame([Permission::InvoicesView->value], $role->permissions->pluck('name')->all());
    }

    public function test_super_admin_role_cannot_be_edited_or_deleted(): void
    {
        $this->actingAs($this->admin(), 'private');
        $role = Role::findByName(RoleName::SuperAdmin->value, 'private');

        $this->get(route('private.authorization.roles.edit', $role))->assertForbidden();
        $this->put(route('private.authorization.roles.update', $role), ['name' => 'x'])->assertForbidden();
        $this->delete(route('private.authorization.roles.destroy', $role))->assertForbidden();
    }

    public function test_built_in_and_assigned_roles_cannot_be_deleted_but_unused_custom_ones_can(): void
    {
        $this->actingAs($this->admin(), 'private');

        $this->delete(route('private.authorization.roles.destroy', Role::findByName(RoleName::Auditor->value, 'private')))
            ->assertSessionHasErrors('role');

        $custom = Role::create(['name' => 'custom', 'guard_name' => 'private']);
        PrivateUser::factory()->withRole(RoleName::Auditor)->create()->assignRole($custom);

        $this->delete(route('private.authorization.roles.destroy', $custom))->assertSessionHasErrors('role');

        $unused = Role::create(['name' => 'unused', 'guard_name' => 'private']);
        $this->delete(route('private.authorization.roles.destroy', $unused))->assertRedirect();
        $this->assertDatabaseMissing('roles', ['name' => 'unused']);
    }

    public function test_edit_page_includes_current_permissions(): void
    {
        $this->actingAs($this->admin(), 'private');
        $role = Role::findByName(RoleName::BillingClerk->value, 'private');

        $this->get(route('private.authorization.roles.edit', $role))
            ->assertInertia(fn ($page) => $page
                ->component('authorization/roles/Edit')
                ->where('role.name', RoleName::BillingClerk->value)
                ->has('role.permissions')
            );
    }
}
