<?php

namespace Tests\Admin\Feature\PropertyHealth;

use App\Admin\Models\AdminUser;
use App\Admin\Models\PropertyRepairRun;
use App\Admin\Services\PropertyHealth\RepairAction;
use App\Admin\Services\PropertyHealth\RepairRunner;
use App\Admin\Services\PropertyHealth\RowWriter;
use App\Private\Models\Treasury\PropertyOwner;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyOwnerFactory;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

class PropertyHealthControllerTest extends TenantTestCase
{
    private AdminUser $admin;

    private PropertyOwner $owner;

    private PropertyRepairRun $run;

    protected function setUp(): void
    {
        parent::setUp();

        // Not persisted: the central admin_users table is not reachable while tenancy is initialized.
        $this->admin = (new AdminUser)->forceFill(['id' => 7, 'name' => 'Dev Admin']);
        $this->owner = PropertyOwnerFactory::new()->for(PropertyFactory::new()->create())->create(['name' => 'Ana Perez']);

        $action = new class implements RepairAction
        {
            public function key(): string
            {
                return 'test.rename-owner';
            }

            public function apply(array $params, RowWriter $writer): array
            {
                $writer->update('property_owners', $params['id'], ['name' => 'Ana Pérez']);

                return [];
            }
        };
        $params = ['id' => $this->owner->id];
        $this->run = (new RepairRunner)->apply($action, $params, $this->admin, 'Accent lost in the DFU migration', (new RepairRunner)->preview($action, $params)->token());
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('admin.property-health.index', $this->tenant))->assertRedirect();
        $this->get(route('admin.property-health.runs.index', $this->tenant))->assertRedirect();
        $this->get(route('admin.property-health.runs.show', [$this->tenant, $this->run->id]))->assertRedirect();
        $this->post(route('admin.property-health.runs.revert', [$this->tenant, $this->run->id]))->assertRedirect();
    }

    public function test_the_overview_and_history_list_the_applied_run(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.property-health.index', $this->tenant))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('property-health/Index', false)
                ->where('tenant.id', $this->tenant->id)
                ->has('recentRuns', 1)
                ->where('recentRuns.0.id', $this->run->id));

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.property-health.runs.index', $this->tenant))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('property-health/Runs', false)->has('runs.data', 1));
    }

    public function test_a_run_shows_what_it_touched_and_flags_later_changes(): void
    {
        $url = route('admin.property-health.runs.show', [$this->tenant, $this->run->id]);

        $this->actingAs($this->admin, 'admin')->get($url)->assertOk()->assertInertia(fn ($page) => $page
            ->component('property-health/RunShow', false)
            ->has('snapshots.data', 1)
            ->where('snapshots.data.0.before.name', 'Ana Perez')
            ->where('snapshots.data.0.after.name', 'Ana Pérez')
            ->has('conflicts', 0));

        DB::table('property_owners')->where('id', $this->owner->id)->update(['name' => 'Edited by staff']);

        $this->actingAs($this->admin, 'admin')->get($url)->assertInertia(fn ($page) => $page
            ->has('conflicts', 1)
            ->where('conflicts.0.key', 'property_owners:'.$this->owner->id));
    }

    public function test_reverting_restores_the_data(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.property-health.runs.revert', [$this->tenant, $this->run->id]), ['reason' => 'Reverting the accent fix'])
            ->assertRedirect(route('admin.property-health.runs.show', [$this->tenant, $this->run->id]));

        $this->assertSame('Ana Perez', $this->owner->fresh()->name);
        $this->assertSame(PropertyRepairRun::STATUS_REVERTED, $this->run->fresh()->status);
        $this->assertSame('Dev Admin', $this->run->fresh()->reverted_by_name);
    }

    public function test_reverting_needs_a_reason_and_overrides_for_conflicts(): void
    {
        $url = route('admin.property-health.runs.revert', [$this->tenant, $this->run->id]);

        $this->actingAs($this->admin, 'admin')->post($url, ['reason' => 'short'])->assertSessionHasErrors('reason');
        $this->assertSame('Ana Pérez', $this->owner->fresh()->name);

        DB::table('property_owners')->where('id', $this->owner->id)->update(['name' => 'Edited by staff']);

        $this->actingAs($this->admin, 'admin')->post($url, ['reason' => 'Reverting the accent fix'])->assertSessionHasErrors('conflicts');
        $this->assertSame('Edited by staff', $this->owner->fresh()->name);

        $this->actingAs($this->admin, 'admin')
            ->post($url, ['reason' => 'Reverting the accent fix', 'overrides' => ['property_owners:'.$this->owner->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame('Ana Perez', $this->owner->fresh()->name);
    }
}
