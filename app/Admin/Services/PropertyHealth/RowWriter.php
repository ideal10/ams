<?php

namespace App\Admin\Services\PropertyHealth;

use App\Admin\Models\PropertyRepairSnapshot;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only way a repair action may change data. Every insert, update and
 * delete goes through the query builder (no model events, so a revert is exact)
 * and is recorded as a before/after pair, in memory for a preview and in
 * `property_repair_snapshots` for a real run.
 *
 * Tables are expected to have a single `id` primary key.
 */
class RowWriter
{
    /** @var list<array{table: string, id: string, operation: string, before: array<string, mixed>|null, after: array<string, mixed>|null}> */
    private array $changes = [];

    /**
     * @param  string|null  $runId  When set, each change is also stored as a snapshot of that run.
     */
    public function __construct(private readonly ?string $runId = null) {}

    /**
     * @param  array<string, mixed>  $row  Must include the `id`.
     */
    public function insert(string $table, array $row): void
    {
        $this->assertTable($table);
        $id = $this->idOf($row);

        DB::table($table)->insert($row);

        $this->record($table, $id, PropertyRepairSnapshot::CREATED, null, $this->fetch($table, $id));
    }

    /**
     * @param  array<string, mixed>  $changes  Column => new value.
     */
    public function update(string $table, string $id, array $changes): void
    {
        $this->assertTable($table);
        $before = $this->fetch($table, $id, lock: true) ?? throw new InvalidArgumentException("No row {$id} in {$table}.");

        DB::table($table)->where('id', $id)->update($changes);

        $after = $this->fetch($table, $id);

        if ($before === $after) {
            return;
        }

        $this->record($table, $id, PropertyRepairSnapshot::UPDATED, $before, $after);
    }

    public function delete(string $table, string $id): void
    {
        $this->assertTable($table);
        $before = $this->fetch($table, $id, lock: true) ?? throw new InvalidArgumentException("No row {$id} in {$table}.");

        DB::table($table)->where('id', $id)->delete();

        $this->record($table, $id, PropertyRepairSnapshot::DELETED, $before, null);
    }

    /**
     * @return list<array{table: string, id: string, operation: string, before: array<string, mixed>|null, after: array<string, mixed>|null}>
     */
    public function changes(): array
    {
        return $this->changes;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetch(string $table, string $id, bool $lock = false): ?array
    {
        $query = DB::table($table)->where('id', $id);

        if ($lock) {
            $query->lockForUpdate();
        }

        $row = $query->first();

        return $row === null ? null : (array) $row;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function idOf(array $row): string
    {
        return isset($row['id']) && $row['id'] !== '' ? (string) $row['id'] : throw new InvalidArgumentException('A row written through RowWriter needs an id.');
    }

    private function assertTable(string $table): void
    {
        if (! preg_match('/^[a-z0-9_]+$/', $table)) {
            throw new InvalidArgumentException("Invalid table name [{$table}].");
        }
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function record(string $table, string $id, string $operation, ?array $before, ?array $after): void
    {
        $this->changes[] = compact('table', 'id', 'operation', 'before', 'after');

        if ($this->runId === null) {
            return;
        }

        PropertyRepairSnapshot::create([
            'run_id' => $this->runId,
            'sequence' => count($this->changes),
            'table_name' => $table,
            'row_id' => $id,
            'operation' => $operation,
            'before' => $before === null ? null : RowCodec::encode($before),
            'after' => $after === null ? null : RowCodec::encode($after),
        ]);
    }
}
