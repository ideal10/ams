<?php

namespace Tests\Admin\Feature\PropertyHealth;

use App\Admin\Models\AdminUser;
use App\Admin\Models\PropertyRepairRun;
use App\Admin\Models\PropertyRepairSnapshot;
use App\Admin\Services\PropertyHealth\RepairAction;
use App\Admin\Services\PropertyHealth\RepairRunner;
use App\Admin\Services\PropertyHealth\RevertRunner;
use App\Admin\Services\PropertyHealth\RowCodec;
use App\Admin\Services\PropertyHealth\RowWriter;
use App\Private\Models\Treasury\PropertyOwner;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyOwnerFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TenantTestCase;

class RepairRunnerTest extends TenantTestCase
{
    private AdminUser $admin;

    private PropertyOwner $owner;

    protected function setUp(): void
    {
        parent::setUp();

        // Not persisted: the central admin_users table is not reachable while tenancy is initialized.
        $this->admin = (new AdminUser)->forceFill(['id' => 7, 'name' => 'Dev Admin']);
        $this->owner = PropertyOwnerFactory::new()->for(PropertyFactory::new()->create())->create(['name' => 'Ana Perez', 'identification_number' => '0']);
    }

    public function test_preview_reports_the_changes_without_persisting_them(): void
    {
        $preview = (new RepairRunner)->preview($this->renameAction(), ['id' => $this->owner->id, 'name' => 'Ana Pérez']);

        $this->assertSame(['property_owners' => ['created' => 0, 'updated' => 1, 'deleted' => 0]], $preview->countsByTable());
        $this->assertSame('Ana Perez', $preview->changes[0]['before']['name']);
        $this->assertSame('Ana Pérez', $preview->changes[0]['after']['name']);
        $this->assertSame('Ana Perez', $this->owner->fresh()->name);
        $this->assertSame(0, PropertyRepairRun::count());
    }

    public function test_apply_writes_the_change_a_snapshot_and_the_run(): void
    {
        $params = ['id' => $this->owner->id, 'name' => 'Ana Pérez'];
        $token = (new RepairRunner)->preview($this->renameAction(), $params)->token();

        $run = (new RepairRunner)->apply($this->renameAction(), $params, $this->admin, 'Accent lost in the DFU migration', $token);

        $this->assertSame('Ana Pérez', $this->owner->fresh()->name);
        $this->assertSame(7, $run->admin_id);
        $this->assertSame('Dev Admin', $run->admin_name);
        $this->assertSame('Accent lost in the DFU migration', $run->reason);
        $this->assertSame(PropertyRepairRun::STATUS_APPLIED, $run->status);

        $snapshot = $run->snapshots()->sole();
        $this->assertSame(PropertyRepairSnapshot::UPDATED, $snapshot->operation);
        $this->assertSame('Ana Perez', $snapshot->beforeRow()['name']);
        $this->assertSame('Ana Pérez', $snapshot->afterRow()['name']);
    }

    public function test_apply_needs_a_real_reason(): void
    {
        $params = ['id' => $this->owner->id, 'name' => 'Ana Pérez'];
        $token = (new RepairRunner)->preview($this->renameAction(), $params)->token();

        try {
            (new RepairRunner)->apply($this->renameAction(), $params, $this->admin, 'fix', $token);
            $this->fail('A too short reason was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $this->assertSame('Ana Perez', $this->owner->fresh()->name);
        $this->assertSame(0, PropertyRepairRun::count());
    }

    public function test_apply_refuses_a_wrong_or_stale_token_and_leaves_no_trace(): void
    {
        $params = ['id' => $this->owner->id, 'name' => 'Ana Pérez'];
        $token = (new RepairRunner)->preview($this->renameAction(), $params)->token();

        DB::table('property_owners')->where('id', $this->owner->id)->update(['name' => 'Changed meanwhile']);

        try {
            (new RepairRunner)->apply($this->renameAction(), $params, $this->admin, 'Accent lost in the DFU migration', $token);
            $this->fail('A stale preview token was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('confirmation', $e->errors());
        }

        $this->assertSame('Changed meanwhile', $this->owner->fresh()->name);
        $this->assertSame(0, PropertyRepairRun::count());
        $this->assertSame(0, PropertyRepairSnapshot::count());
    }

    public function test_an_action_that_fails_halfway_rolls_everything_back(): void
    {
        $action = new class implements RepairAction
        {
            public function key(): string
            {
                return 'test.fails';
            }

            public function apply(array $params, RowWriter $writer): array
            {
                $writer->update('property_owners', $params['id'], ['name' => 'Half done']);

                throw new RuntimeException('boom');
            }
        };

        try {
            (new RepairRunner)->apply($action, ['id' => $this->owner->id], $this->admin, 'A reason that is long enough', 'ABC123');
            $this->fail('The failing action did not throw.');
        } catch (RuntimeException) {
        }

        $this->assertSame('Ana Perez', $this->owner->fresh()->name);
        $this->assertSame(0, PropertyRepairRun::count());
        $this->assertSame(0, PropertyRepairSnapshot::count());
    }

    public function test_revert_restores_updated_created_and_deleted_rows_exactly(): void
    {
        $deleted = PropertyOwnerFactory::new()->for($this->owner->property)->create(['name' => 'To delete']);
        $deletedBefore = (array) DB::table('property_owners')->where('id', $deleted->id)->first();
        $ownerBefore = (array) DB::table('property_owners')->where('id', $this->owner->id)->first();
        $newId = (string) Str::ulid();

        $action = new class($newId, $this->owner->property_id) implements RepairAction
        {
            public function __construct(private string $newId, private string $propertyId) {}

            public function key(): string
            {
                return 'test.mixed';
            }

            public function apply(array $params, RowWriter $writer): array
            {
                $writer->update('property_owners', $params['update'], ['name' => 'Renamed', 'is_main' => true]);
                $writer->delete('property_owners', $params['delete']);
                $writer->insert('property_owners', [
                    'id' => $this->newId, 'fiscal_year' => 2024, 'name' => 'Created', 'identification_type' => 'cc',
                    'identification_number' => '1', 'order' => 9, 'is_main' => false, 'property_id' => $this->propertyId,
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                return ['touched' => 3];
            }
        };
        $params = ['update' => $this->owner->id, 'delete' => $deleted->id];
        $token = (new RepairRunner)->preview($action, $params)->token();
        $run = (new RepairRunner)->apply($action, $params, $this->admin, 'Testing the whole round trip', $token);

        $this->assertSame('Renamed', $this->owner->fresh()->name);
        $this->assertNull(PropertyOwner::find($deleted->id));
        $this->assertNotNull(PropertyOwner::find($newId));

        (new RevertRunner)->revert($run, $this->admin, 'Reverting the round trip test');

        $this->assertSame($ownerBefore, (array) DB::table('property_owners')->where('id', $this->owner->id)->first());
        $this->assertSame($deletedBefore, (array) DB::table('property_owners')->where('id', $deleted->id)->first());
        $this->assertNull(PropertyOwner::find($newId));
        $this->assertSame(PropertyRepairRun::STATUS_REVERTED, $run->fresh()->status);
        $this->assertSame('Dev Admin', $run->fresh()->reverted_by_name);
    }

    public function test_revert_refuses_rows_changed_after_the_run_unless_overridden(): void
    {
        $params = ['id' => $this->owner->id, 'name' => 'Ana Pérez'];
        $token = (new RepairRunner)->preview($this->renameAction(), $params)->token();
        $run = (new RepairRunner)->apply($this->renameAction(), $params, $this->admin, 'Accent lost in the DFU migration', $token);

        DB::table('property_owners')->where('id', $this->owner->id)->update(['name' => 'Edited by staff']);

        $conflicts = (new RevertRunner)->conflicts($run);
        $this->assertSame(['property_owners:'.$this->owner->id], array_column($conflicts, 'key'));

        try {
            (new RevertRunner)->revert($run, $this->admin, 'Reverting the accent fix');
            $this->fail('A conflicting revert was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('conflicts', $e->errors());
        }
        $this->assertSame('Edited by staff', $this->owner->fresh()->name);

        (new RevertRunner)->revert($run, $this->admin, 'Reverting the accent fix', ['property_owners:'.$this->owner->id]);
        $this->assertSame('Ana Perez', $this->owner->fresh()->name);
    }

    public function test_a_run_cannot_be_reverted_twice(): void
    {
        $params = ['id' => $this->owner->id, 'name' => 'Ana Pérez'];
        $token = (new RepairRunner)->preview($this->renameAction(), $params)->token();
        $run = (new RepairRunner)->apply($this->renameAction(), $params, $this->admin, 'Accent lost in the DFU migration', $token);
        (new RevertRunner)->revert($run, $this->admin, 'Reverting the accent fix');

        $this->expectException(ValidationException::class);

        (new RevertRunner)->revert($run, $this->admin, 'Reverting the accent fix again');
    }

    public function test_row_codec_round_trips_invalid_utf8_byte_for_byte(): void
    {
        $row = ['id' => 'a', 'name' => "Mu\xF1oz", 'count' => 3, 'nothing' => null, 'ratio' => 1.0, 'text' => 'Ñandú'];

        $this->assertSame($row, RowCodec::decode(RowCodec::encode($row)));
    }

    private function renameAction(): RepairAction
    {
        return new class implements RepairAction
        {
            public function key(): string
            {
                return 'test.rename-owner';
            }

            public function apply(array $params, RowWriter $writer): array
            {
                $writer->update('property_owners', $params['id'], ['name' => $params['name']]);

                return ['renamed' => 1];
            }
        };
    }
}
