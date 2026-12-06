<?php

namespace Tests\Private\Feature\Audit;

use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Models\Authorization\Role;
use App\Private\Models\PrivateUser;
use Spatie\Activitylog\Models\Activity;
use Tests\TenantTestCase;

class AuthorizationChangeAuditTest extends TenantTestCase
{
    public function test_assigning_and_removing_a_role_is_logged_with_the_acting_user(): void
    {
        $admin = PrivateUser::factory()->create();
        $staff = PrivateUser::factory()->withoutRoles()->create();
        $this->actingAs($admin, 'private');

        $staff->assignRole(RoleName::Auditor->value);
        $staff->removeRole(RoleName::Auditor->value);

        $attached = Activity::where('subject_id', $staff->id)->where('event', 'roles_attached')->firstOrFail();
        $detached = Activity::where('subject_id', $staff->id)->where('event', 'roles_detached')->firstOrFail();

        $this->assertSame($admin->id, $attached->causer_id);
        $this->assertSame([RoleName::Auditor->value], $attached->properties['added_roles']);
        $this->assertSame([RoleName::Auditor->value], $detached->properties['removed_roles']);
        $this->assertSame('access', $attached->log_name);
    }

    public function test_granting_and_revoking_role_permissions_is_logged_once_each(): void
    {
        $this->actingAs(PrivateUser::factory()->create(), 'private');
        $role = Role::findByName(RoleName::HumanResources->value, 'private');

        $role->givePermissionTo(Permission::InvoicesView->value);
        $role->revokePermissionTo(Permission::InvoicesView->value);

        $this->assertSame(1, Activity::where('subject_type', (new Role)->getMorphClass())->where('event', 'permissions_attached')->count());
        $this->assertSame(1, Activity::where('subject_type', (new Role)->getMorphClass())->where('event', 'permissions_detached')->count());
    }

    public function test_role_rename_is_logged_through_the_model(): void
    {
        $this->actingAs(PrivateUser::factory()->create(), 'private');
        $role = Role::findByName(RoleName::BillingClerk->value, 'private');

        $role->update(['name' => 'billing_assistant']);

        $activity = Activity::where('subject_type', (new Role)->getMorphClass())->where('event', 'updated')->firstOrFail();

        $this->assertSame('billing_assistant', $activity->attribute_changes['attributes']['name']);
    }
}
