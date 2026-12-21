<?php

namespace Tests\Office\Feature\Navigation;

use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\OfficeUser;
use Database\Factories\Office\Models\Treasury\PropertyMutation\PropertyMutationFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\ExemptionFactory;
use Illuminate\Support\Facades\Schema;
use Tests\TenantTestCase;

class DashboardTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();
    }

    public function test_dashboard_shows_the_modules_the_user_can_open(): void
    {
        $this->actingAs(OfficeUser::factory()->withRole(RoleName::BillingClerk)->create(), 'office')
            ->get(route('office.root'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('modules', fn ($modules): bool => collect($modules)->pluck('key')->all() === ['treasury'])
                ->where('modules.0.href', '/office/treasury')
                ->where('navigation.module', null)
                ->where('navigation.items', [])
            );

        $this->actingAs(OfficeUser::factory()->create(), 'office')
            ->get(route('office.root'))
            ->assertInertia(fn ($page) => $page->has('modules', 3));
    }

    public function test_pending_work_counters_follow_the_routes_the_user_can_reach(): void
    {
        PropertyMutationFactory::new()->count(3)->create();
        ExemptionFactory::new()->create(['financiero_sync_error' => 'Financiero no respondió']);
        ExemptionFactory::new()->create();

        $this->actingAs(OfficeUser::factory()->withPermissions(Permission::ExemptionsView)->create(), 'office')
            ->get(route('office.root'))
            ->assertInertia(fn ($page) => $page
                ->missing('pendingWork')
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('pendingWork', 1)
                    ->where('pendingWork.0.key', 'unposted_exemption_vouchers')
                    ->where('pendingWork.0.count', 1)
                    ->where('pendingWork.0.module', 'treasury')
                )
            );

        $this->actingAs(OfficeUser::factory()->create(), 'office')
            ->get(route('office.root'))
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('pendingWork', 6)
                    ->where('pendingWork.0.key', 'property_mutation_drafts')
                    ->where('pendingWork.0.count', 3)
                    ->where('pendingWork.4.key', 'financiero_postings_needing_attention')
                    ->where('pendingWork.4.count', 0)
                    ->where('pendingWork.5.key', 'unrecorded_ledger_events')
                    ->where('pendingWork.5.count', 0)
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

        $this->actingAs(OfficeUser::factory()->create(), 'office')
            ->get(route('office.root'))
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
        $user = OfficeUser::factory()->create();
        $other = OfficeUser::factory()->create();

        $this->actingAs($user, 'office');
        $own = PropertyMutationFactory::new()->create();
        $this->actingAs($other, 'office');
        PropertyMutationFactory::new()->create();

        $this->actingAs($user, 'office')
            ->get(route('office.root'))
            ->assertInertia(fn ($page) => $page
                ->where('activityLogHref', "/office/audit/activity_log?causer_id={$user->id}")
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('recentActivity', 1)
                    ->where('recentActivity.0.subject_id', $own->id)
                    ->where('recentActivity.0.subject_type', 'Mutación predial')
                )
            );
    }

    public function test_activity_log_link_is_hidden_without_access_to_the_log(): void
    {
        $this->actingAs(OfficeUser::factory()->withPermissions(Permission::InvoicesView)->create(), 'office')
            ->get(route('office.root'))
            ->assertInertia(fn ($page) => $page->where('activityLogHref', null));
    }

    public function test_users_without_modules_still_reach_the_dashboard(): void
    {
        $this->actingAs(OfficeUser::factory()->withoutRoles()->create(), 'office')
            ->get(route('office.root'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('modules', []));
    }
}
