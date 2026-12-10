<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;
use Throwable;

/**
 * Sets one timestamp of a row to a date and time the reviewer types (UTC).
 */
class SetTimestamp implements ProposesRepair
{
    public function key(): string
    {
        return 'timestamps.set-value';
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        return [
            'label' => 'Type the correct date and time',
            'description' => 'Replaces one timestamp with the value you enter, in UTC.',
            'fields' => [
                ['name' => 'column', 'label' => 'Timestamp', 'type' => 'select', 'required' => true, 'options' => TimestampColumns::options($subjectType, $subjectId, withAll: false)],
                ['name' => 'value', 'label' => 'New value (YYYY-MM-DD HH:MM:SS, UTC)', 'type' => 'text', 'required' => true],
            ],
        ];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        [$table, $id] = TimestampColumns::target($params);
        [$column] = TimestampColumns::columns($table, $id, $params['column'] ?? null);
        $old = TimestampColumns::row($table, $id)[$column];

        try {
            $new = TimestampColumns::parse((string) ($params['value'] ?? ''));
        } catch (Throwable) {
            throw Subject::invalid('value', 'Use the format YYYY-MM-DD HH:MM:SS.');
        }

        if ($new->format(TimestampColumns::FORMAT) !== trim((string) $params['value'])) {
            throw Subject::invalid('value', 'That is not a valid date and time.');
        }

        TimestampColumns::guardBusinessDate($table, $column, $old, $new);

        $writer->update($table, $id, [$column => $new->format(TimestampColumns::FORMAT)]);

        return ['table' => $table, 'id' => $id, 'column' => $column];
    }
}
