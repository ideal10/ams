<?php

namespace Tests\Admin\Feature\PropertyHealth;

use App\Admin\Models\AdminUser;
use App\Admin\Models\PropertyRepairRun;
use App\Admin\Services\PropertyHealth\CheckRegistry;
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

    public function test_the_overview_lists_every_check_by_category_without_scanning(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.property-health.index', $this->tenant))
            ->assertInertia(fn ($page) => $page
                ->has('categories', count(CheckRegistry::CATEGORIES))
                ->where('categories.0.key', 'properties')
                ->has('categories.0.checks.0', fn ($check) => $check->hasAll(['key', 'title', 'category', 'severity', 'summary'])));
    }

    public function test_a_check_count_is_loaded_on_demand(): void
    {
        DB::table('property_owners')->where('id', $this->owner->id)->update(['identification_number' => '0']);

        $this->actingAs($this->admin, 'admin')
            ->getJson(route('admin.property-health.checks.count', [$this->tenant, 'owners.placeholder-document']))
            ->assertOk()
            ->assertExactJson(['count' => 1, 'dismissed' => 0, 'capped' => false]);
    }

    public function test_a_check_page_explains_the_check_and_lists_its_findings(): void
    {
        DB::table('property_owners')->where('id', $this->owner->id)->update(['identification_number' => '0']);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.property-health.checks.show', [$this->tenant, 'owners.placeholder-document']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('property-health/Check', false)
                ->where('check.key', 'owners.placeholder-document')
                ->where('check.severity', 'info')
                ->has('check.explanation.what')
                ->has('check.columns')
                ->has('findings.data', 1)
                ->where('findings.data.0.subject_id', $this->owner->id)
                ->where('findings.data.0.evidence.identification_number', '0'));
    }

    public function test_an_unknown_check_is_a_404_and_guests_are_redirected(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.property-health.checks.show', [$this->tenant, 'nope.nothing']))
            ->assertNotFound();
        $this->actingAs($this->admin, 'admin')
            ->getJson(route('admin.property-health.checks.count', [$this->tenant, 'nope.nothing']))
            ->assertNotFound();

        auth('admin')->logout();
        $this->get(route('admin.property-health.checks.show', [$this->tenant, 'owners.no-main']))->assertRedirect();
        $this->get(route('admin.property-health.checks.count', [$this->tenant, 'owners.no-main']))->assertRedirect();
    }

    public function test_the_review_flow_proposes_previews_and_applies_a_repair(): void
    {
        DB::table('property_owners')->where('id', $this->owner->id)->update(['identification_type' => 'CC']);
        $check = 'owners.invalid-type';

        $this->actingAs($this->admin, 'admin')
            ->getJson(route('admin.property-health.checks.proposals', [$this->tenant, $check, 'subject_id' => $this->owner->id]))
            ->assertOk()
            ->assertJsonPath('proposals.0.key', 'owners.set-type')
            ->assertJsonPath('proposals.0.fields.0.suggestion', 'cc');

        $input = ['repair' => 'owners.set-type', 'subject_id' => $this->owner->id, 'params' => ['type' => 'cc']];

        $preview = $this->actingAs($this->admin, 'admin')
            ->postJson(route('admin.property-health.checks.preview', [$this->tenant, $check]), $input)
            ->assertOk()
            ->assertJsonPath('counts.property_owners.updated', 1)
            ->assertJsonPath('changes.0.before.identification_type', 'CC')
            ->assertJsonPath('changes.0.after.identification_type', 'cc');
        $this->assertSame('CC', $this->owner->fresh()->getRawOriginal('identification_type'));

        $this->actingAs($this->admin, 'admin')
            ->postJson(route('admin.property-health.checks.apply', [$this->tenant, $check]), $input + ['reason' => 'Upper-case type from the import', 'confirmation' => $preview->json('token')])
            ->assertOk()
            ->assertJsonStructure(['run_id']);

        $this->assertSame('cc', $this->owner->fresh()->getRawOriginal('identification_type'));
        $this->assertSame(2, PropertyRepairRun::count());
    }

    public function test_apply_refuses_a_wrong_token_a_missing_reason_and_a_repair_the_check_does_not_offer(): void
    {
        DB::table('property_owners')->where('id', $this->owner->id)->update(['identification_type' => 'CC']);
        $url = route('admin.property-health.checks.apply', [$this->tenant, 'owners.invalid-type']);
        $input = ['repair' => 'owners.set-type', 'subject_id' => $this->owner->id, 'params' => ['type' => 'cc']];

        $this->actingAs($this->admin, 'admin')->postJson($url, $input + ['reason' => 'Upper-case type from the import', 'confirmation' => 'WRONG1'])
            ->assertUnprocessable()->assertJsonValidationErrors('confirmation');
        $this->actingAs($this->admin, 'admin')->postJson($url, $input + ['confirmation' => 'WRONG1'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->actingAs($this->admin, 'admin')->postJson($url, ['repair' => 'properties.restore'] + $input + ['reason' => 'Upper-case type from the import', 'confirmation' => 'WRONG1'])
            ->assertUnprocessable()->assertJsonValidationErrors('repair');

        $this->assertSame('CC', $this->owner->fresh()->getRawOriginal('identification_type'));
    }

    public function test_params_cannot_override_the_subject(): void
    {
        DB::table('property_owners')->where('id', $this->owner->id)->update(['identification_type' => 'CC']);
        $other = PropertyOwnerFactory::new()->for($this->owner->property)->create(['identification_type' => 'cc', 'order' => 2]);

        $this->actingAs($this->admin, 'admin')
            ->postJson(route('admin.property-health.checks.preview', [$this->tenant, 'owners.invalid-type']), [
                'repair' => 'owners.set-type', 'subject_id' => $this->owner->id, 'params' => ['type' => 'nit', 'subject_id' => $other->id],
            ])
            ->assertOk()
            ->assertJsonPath('changes.0.id', $this->owner->id);
    }

    public function test_a_finding_that_no_longer_exists_cannot_be_previewed(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->postJson(route('admin.property-health.checks.preview', [$this->tenant, 'owners.invalid-type']), [
                'repair' => 'owners.set-type', 'subject_id' => $this->owner->id, 'params' => ['type' => 'cc'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('subject_id');
    }

    public function test_dismissing_and_restoring_a_finding_over_http(): void
    {
        DB::table('property_owners')->where('id', $this->owner->id)->update(['identification_number' => '0']);
        $check = 'owners.placeholder-document';

        $this->actingAs($this->admin, 'admin')
            ->postJson(route('admin.property-health.checks.dismiss', [$this->tenant, $check]), ['subject_id' => $this->owner->id, 'reason' => 'Legacy placeholder, owner unknown'])
            ->assertOk();

        $this->actingAs($this->admin, 'admin')
            ->getJson(route('admin.property-health.checks.count', [$this->tenant, $check]))
            ->assertExactJson(['count' => 0, 'dismissed' => 1, 'capped' => false]);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.property-health.checks.show', [$this->tenant, $check, 'dismissed' => 1]))
            ->assertInertia(fn ($page) => $page
                ->where('showDismissed', true)
                ->has('findings.data', 1)
                ->where('findings.data.0.dismissal.reason', 'Legacy placeholder, owner unknown'));

        $this->actingAs($this->admin, 'admin')
            ->deleteJson(route('admin.property-health.checks.restore', [$this->tenant, $check]), ['subject_id' => $this->owner->id])
            ->assertOk();

        $this->actingAs($this->admin, 'admin')
            ->getJson(route('admin.property-health.checks.count', [$this->tenant, $check]))
            ->assertExactJson(['count' => 1, 'dismissed' => 0, 'capped' => false]);
    }

    public function test_the_write_endpoints_redirect_guests(): void
    {
        foreach (['preview', 'apply', 'dismiss'] as $action) {
            $this->post(route("admin.property-health.checks.{$action}", [$this->tenant, 'owners.no-main']))->assertRedirect();
        }
    }
}
