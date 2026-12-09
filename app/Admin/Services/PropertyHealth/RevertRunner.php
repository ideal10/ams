<?php

namespace App\Admin\Services\PropertyHealth;

use App\Admin\Models\AdminUser;
use App\Admin\Models\PropertyRepairRun;
use App\Admin\Models\PropertyRepairSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Undoes a repair run from its snapshots, newest change first.
 *
 * A row that was changed again after the run (or restored/removed by someone
 * else) is a conflict: reverting it would overwrite later work, so it is
 * refused unless the reviewer explicitly overrides that row.
 */
class RevertRunner
{
    /**
     * Rows whose current state is not the one the run left behind.
     *
     * @return list<array{key: string, table: string, id: string, expected: array<string, mixed>|null, actual: array<string, mixed>|null}>
     */
    public function conflicts(PropertyRepairRun $run): array
    {
        $conflicts = [];

        foreach ($this->lastChangePerRow($run) as $snapshot) {
            $current = $this->fetch($snapshot->table_name, $snapshot->row_id);
            $expected = $snapshot->afterRow();

            $matches = $expected === null
                ? $current === null
                : $current !== null && RowCodec::encode($current) === $snapshot->after;

            if (! $matches) {
                $conflicts[] = [
                    'key' => $this->key($snapshot),
                    'table' => $snapshot->table_name,
                    'id' => $snapshot->row_id,
                    'expected' => $expected,
                    'actual' => $current,
                ];
            }
        }

        return $conflicts;
    }

    /**
     * @param  list<string>  $overrides  Conflict keys (`table:id`) the reviewer chose to overwrite.
     *
     * @throws ValidationException
     */
    public function revert(PropertyRepairRun $run, AdminUser $admin, string $reason, array $overrides = []): PropertyRepairRun
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < RepairRunner::MIN_REASON_LENGTH) {
            throw ValidationException::withMessages([
                'reason' => 'Explain why this run is being reverted (at least '.RepairRunner::MIN_REASON_LENGTH.' characters).',
            ]);
        }

        return DB::transaction(function () use ($run, $admin, $reason, $overrides) {
            $run = PropertyRepairRun::query()->lockForUpdate()->findOrFail($run->id);

            if ($run->status !== PropertyRepairRun::STATUS_APPLIED) {
                throw ValidationException::withMessages(['run' => 'This run was already reverted.']);
            }

            $unresolved = array_values(array_diff(array_column($this->conflicts($run), 'key'), $overrides));

            if ($unresolved !== []) {
                throw ValidationException::withMessages([
                    'conflicts' => 'Rows changed after this run: '.implode(', ', $unresolved).'. Review them and override each one you want to overwrite.',
                ]);
            }

            foreach ($run->snapshots()->reorder('sequence', 'desc')->get() as $snapshot) {
                $this->undo($snapshot);
            }

            $run->update([
                'status' => PropertyRepairRun::STATUS_REVERTED,
                'reverted_at' => now(),
                'reverted_by_name' => $admin->name,
                'revert_reason' => $reason,
            ]);

            activity('property_repair')
                ->causedBy($admin)
                ->performedOn($run)
                ->withProperties(['action' => $run->action_key, 'reason' => $reason, 'overrides' => $overrides])
                ->log('Property repair reverted');

            return $run;
        });
    }

    private function undo(PropertyRepairSnapshot $snapshot): void
    {
        $table = $snapshot->table_name;
        $id = $snapshot->row_id;
        $before = $snapshot->beforeRow();
        $exists = $this->fetch($table, $id) !== null;

        if ($before === null) {
            if ($exists) {
                DB::table($table)->where('id', $id)->delete();
            }

            return;
        }

        if ($exists) {
            DB::table($table)->where('id', $id)->update(array_diff_key($before, ['id' => true]));

            return;
        }

        DB::table($table)->insert($before);
    }

    /**
     * @return array<string, PropertyRepairSnapshot>
     */
    private function lastChangePerRow(PropertyRepairRun $run): array
    {
        $last = [];

        foreach ($run->snapshots()->get() as $snapshot) {
            $last[$this->key($snapshot)] = $snapshot;
        }

        return $last;
    }

    private function key(PropertyRepairSnapshot $snapshot): string
    {
        return $snapshot->table_name.':'.$snapshot->row_id;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetch(string $table, string $id): ?array
    {
        $row = DB::table($table)->where('id', $id)->first();

        return $row === null ? null : (array) $row;
    }
}
