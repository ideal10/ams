<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;

/**
 * Brings a timestamp that is earlier than the row's creation up to it:
 * `updated_at` becomes `created_at`, and `deleted_at` becomes the later of
 * `created_at` and `updated_at`.
 */
class AlignTimestamp implements ProposesRepair
{
    public const COLUMNS = [
        'updated_at' => ['timestamps.align-updated', 'Set updated to the creation time', 'Makes updated_at equal to created_at.'],
        'deleted_at' => ['timestamps.align-deleted', 'Set deleted to the latest earlier time', 'Makes deleted_at the later of created_at and updated_at.'],
    ];

    public function __construct(private readonly string $column) {}

    public function key(): string
    {
        return self::COLUMNS[$this->column][0];
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        return ['label' => self::COLUMNS[$this->column][1], 'description' => self::COLUMNS[$this->column][2], 'fields' => []];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        [$table, $id] = TimestampColumns::target($params);
        $row = TimestampColumns::row($table, $id);

        if ($row[$this->column] === null || $row[$this->column] >= $row['created_at']) {
            throw Subject::invalid('subject_id', "{$this->column} is not earlier than created_at.");
        }

        $value = $this->column === 'updated_at' ? $row['created_at'] : max($row['created_at'], $row['updated_at']);

        $writer->update($table, $id, [$this->column => $value]);

        return ['table' => $table, 'id' => $id, 'column' => $this->column];
    }
}
