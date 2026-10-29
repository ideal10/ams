<?php

namespace Tests\Private\Feature\Navigation;

use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Models\PrivateUser;
use Database\Factories\Private\Models\Treasury\PropertyMutation\PropertyMutationFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\ExemptionFactory;
use Illuminate\Support\Facades\Schema;
use Tests\TenantTestCase;

class DashboardTest extends TenantTestCase
{
    public function test_dashboard_shows_the_modules_the_user_can_open(): void
    {
        $this->actingAs(PrivateUser::factory()->withRole(RoleName::BillingClerk)->create(), 'private')
            ->get(route('private.root'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('modules', fn ($modules): bool => collect($modules)->pluck('key')->all() === ['treasury'])
                ->where('modules.0.href', '/private/treasury')
                ->where('navigation.module', null)
                ->where('navigation.items', [])
            );

        $this->actingAs(PrivateUser::factory()->create(), 'private')
            ->get(route('private.root'))
            ->assertInertia(fn ($page) => $page->has('modules', 3));
    }

    public function test_pending_work_counters_follow_the_routes_the_user_can_reach(): void
    {
        PropertyMutationFactory::new()->count(3)->create();
        ExemptionFactory::new()->create(['financiero_sync_error' => 'Financiero no respondió']);
        ExemptionFactory::new()->create();

        $this->actingAs(PrivateUser::factory()->withPermissions(Permission::ExemptionsView)->create(), 'private')
            ->get(route('private.root'))
            ->assertInertia(fn ($page) => $page
                ->missing('pendingWork')
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('pendingWork', 1)
                    ->where('pendingWork.0.key', 'unposted_exemption_vouchers')
                    ->where('pendingWork.0.count', 1)
                    ->where('pendingWork.0.module', 'treasury')
                )
            );

        $this->actingAs(PrivateUser::factory()->create(), 'private')
            ->get(route('private.root'))
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('pendingWork', 4)
                    ->where('pendingWork.0.key', 'property_mutation_drafts')
                    ->where('pendingWork.0.count', 3)
                )
            );
    }

    public function test_a_counter_that_cannot_be_computed_does_not_break_the_dashboard(): void
    {
        Schema::drop('property_mutation_issues');
        Schema::drop('property_mutation_effects');
        Schema::drop('property_mutation_line_owners');
        Schema::drop('property_mutation_lines');
        Schema::drop('property_mutations');

        $this->actingAs(PrivateUser::factory()->create(), 'private')
            ->get(route('private.root'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps(fn ($reload) => $reload
                    ->where('pendingWork.0.key', 'property_mutation_drafts')
                    ->where('pendingWork.0.count', null)
                    ->where('pendingWork.1.count', 0)
                )
            );
    }

    public function test_recent_activity_only_shows_the_users_own_entries(): void
    {
        $user = PrivateUser::factory()->create();
        $other = PrivateUser::factory()->create();

        $this->actingAs($user, 'private');
        $own = PropertyMutationFactory::new()->create();
        $this->actingAs($other, 'private');
        PropertyMutationFactory::new()->create();

        $this->actingAs($user, 'private')
            ->get(route('private.root'))
            ->assertInertia(fn ($page) => $page
                ->where('activityLogHref', "/private/audit/activity_log?causer_id={$user->id}")
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('recentActivity', 1)
                    ->where('recentActivity.0.subject_id', $own->id)
                    ->where('recentActivity.0.subject_type', 'Mutación predial')
                )
            );
    }

    public function test_activity_log_link_is_hidden_without_access_to_the_log(): void
    {
        $this->actingAs(PrivateUser::factory()->withPermissions(Permission::InvoicesView)->create(), 'private')
            ->get(route('private.root'))
            ->assertInertia(fn ($page) => $page->where('activityLogHref', null));
    }

    public function test_users_without_modules_still_reach_the_dashboard(): void
    {
        $this->actingAs(PrivateUser::factory()->withoutRoles()->create(), 'private')
            ->get(route('private.root'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('modules', []));
    }
}
