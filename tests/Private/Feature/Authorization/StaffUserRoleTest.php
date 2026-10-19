<?php

namespace Tests\Private\Feature\Authorization;

use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Models\PrivateUser;
use Spatie\Activitylog\Models\Activity;
use Tests\TenantTestCase;

class StaffUserRoleTest extends TenantTestCase
{
    public function test_index_lists_staff_with_their_roles(): void
    {
        $admin = PrivateUser::factory()->create();
        PrivateUser::factory()->withRole(RoleName::Auditor)->create(['name' => 'Ana Auditora']);

        $this->actingAs($admin, 'private')
            ->get(route('private.authorization.users.index'))
            ->assertInertia(fn ($page) => $page
                ->component('authorization/users/Index')
                ->has('users.data', 2)
                ->has('roles', count(RoleName::cases()))
            );
    }

    public function test_roles_can_be_assigned_and_the_change_is_audited(): void
    {
        $admin = PrivateUser::factory()->create();
        $staff = PrivateUser::factory()->withoutRoles()->create();
        $this->actingAs($admin, 'private');

        $this->put(route('private.authorization.users.update', $staff), ['roles' => [RoleName::BillingClerk->value]])
            ->assertRedirect();

        $this->assertTrue($staff->fresh()->hasRole(RoleName::BillingClerk->value));
        $this->assertSame($admin->id, Activity::where('subject_id', $staff->id)->where('event', 'roles_attached')->firstOrFail()->causer_id);
    }

    public function test_unknown_roles_are_rejected(): void
    {
        $admin = PrivateUser::factory()->create();
        $staff = PrivateUser::factory()->withoutRoles()->create();

        $this->actingAs($admin, 'private')
            ->put(route('private.authorization.users.update', $staff), ['roles' => ['ghost']])
            ->assertSessionHasErrors('roles.0');
    }

    public function test_assigning_roles_requires_its_own_permission(): void
    {
        $viewer = PrivateUser::factory()->withPermissions(Permission::UsersView)->create();
        $staff = PrivateUser::factory()->withoutRoles()->create();

        $this->actingAs($viewer, 'private');

        $this->get(route('private.authorization.users.index'))->assertOk();
        $this->put(route('private.authorization.users.update', $staff), ['roles' => []])->assertForbidden();
    }

    public function test_a_super_admin_cannot_remove_their_own_role(): void
    {
        $admin = PrivateUser::factory()->create();
        PrivateUser::factory()->create();

        $this->actingAs($admin, 'private')
            ->put(route('private.authorization.users.update', $admin), ['roles' => []])
            ->assertSessionHasErrors('roles');

        $this->assertTrue($admin->fresh()->hasRole(RoleName::SuperAdmin->value));
    }

    public function test_the_last_super_admin_cannot_be_demoted(): void
    {
        $onlySuperAdmin = PrivateUser::factory()->create();
        $manager = PrivateUser::factory()->withPermissions(Permission::UsersAssignRoles)->create();

        $this->actingAs($manager, 'private')
            ->put(route('private.authorization.users.update', $onlySuperAdmin), ['roles' => []])
            ->assertSessionHasErrors('roles');

        $this->assertTrue($onlySuperAdmin->fresh()->hasRole(RoleName::SuperAdmin->value));
    }

    public function test_another_super_admin_can_be_demoted_when_one_remains(): void
    {
        $first = PrivateUser::factory()->create();
        $second = PrivateUser::factory()->create();

        $this->actingAs($first, 'private')
            ->put(route('private.authorization.users.update', $second), ['roles' => [RoleName::Auditor->value]])
            ->assertRedirect();

        $this->assertFalse($second->fresh()->hasRole(RoleName::SuperAdmin->value));
    }

    public function test_only_the_roles_that_changed_reach_the_audit_trail(): void
    {
        $admin = PrivateUser::factory()->create();
        $staff = PrivateUser::factory()->withRole(RoleName::Auditor)->create();
        $this->actingAs($admin, 'private');

        $this->put(route('private.authorization.users.update', $staff), [
            'roles' => [RoleName::Auditor->value, RoleName::BillingClerk->value],
        ])->assertRedirect();

        $attached = Activity::where('subject_id', $staff->id)->where('event', 'roles_attached')->get();

        $this->assertCount(1, $attached);
        $this->assertSame([RoleName::BillingClerk->value], $attached->first()->properties['added_roles']);
        $this->assertFalse(Activity::where('subject_id', $staff->id)->where('event', 'roles_detached')->exists());

        $this->put(route('private.authorization.users.update', $staff), ['roles' => [RoleName::BillingClerk->value]])->assertRedirect();

        $this->assertSame(
            [RoleName::Auditor->value],
            Activity::where('subject_id', $staff->id)->where('event', 'roles_detached')->firstOrFail()->properties['removed_roles'],
        );
        $this->assertSame([RoleName::BillingClerk->value], $staff->fresh()->getRoleNames()->all());
    }
}
