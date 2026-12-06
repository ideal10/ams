<?php

namespace Tests\Private\Feature\Audit;

use App\Private\Enums\Authorization\Permission;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Tests\TenantTestCase;

class ActivityLogPageTest extends TenantTestCase
{
    public function test_page_requires_the_audit_permission(): void
    {
        $user = PrivateUser::factory()->withoutRoles()->create();

        $this->actingAs($user, 'private')->get(route('private.audit.activity_log.index'))->assertForbidden();
    }

    public function test_page_lists_activity_with_labels_instead_of_class_names(): void
    {
        $user = PrivateUser::factory()->withPermissions(Permission::ActivityLogView)->create();
        $this->actingAs($user, 'private');

        $statute = Statute::create(['name' => 'Estatuto A', 'applies_from_year' => 2026]);
        $statute->update(['name' => 'Estatuto B']);

        $this->get(route('private.audit.activity_log.index'))
            ->assertInertia(fn ($page) => $page
                ->component('audit/activity-log/Index')
                ->where('activities.data.0.event', 'updated')
                ->where('activities.data.0.subject_type', 'Estatuto')
                ->where('activities.data.0.causer', $user->name)
                ->where('activities.data.0.changes', fn ($changes) => collect($changes)->contains(
                    fn ($change) => $change['attribute'] === 'name'
                        && $change['old'] === 'Estatuto A'
                        && $change['new'] === 'Estatuto B'
                ))
            );
    }

    public function test_filters_narrow_the_listing(): void
    {
        $user = PrivateUser::factory()->withPermissions(Permission::ActivityLogView)->create();
        $this->actingAs($user, 'private');

        Statute::create(['name' => 'Estatuto A', 'applies_from_year' => 2026]);

        $this->get(route('private.audit.activity_log.index', ['event' => 'created', 'subject_type' => (new Statute)->getMorphClass()]))
            ->assertInertia(fn ($page) => $page->has('activities.data', 1));

        $this->get(route('private.audit.activity_log.index', ['event' => 'deleted']))
            ->assertInertia(fn ($page) => $page->has('activities.data', 0));
    }

    public function test_system_activity_is_marked(): void
    {
        Statute::create(['name' => 'Por trabajo', 'applies_from_year' => 2026]);
        $user = PrivateUser::factory()->withPermissions(Permission::ActivityLogView)->create();

        $this->actingAs($user, 'private')
            ->get(route('private.audit.activity_log.index'))
            ->assertInertia(fn ($page) => $page->where('activities.data.0.is_system', true));
    }
}
