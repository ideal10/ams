<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;

/**
 * Moves one or more timestamps of a row by a number of hours: the fix for the
 * legacy system having written Bogota time (UTC-5) where UTC was expected, or
 * the other way round.
 */
class ShiftTimestamps implements ProposesRepair
{
    public const MAX_HOURS = 48;

    public function key(): string
    {
        return 'timestamps.shift';
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        return [
            'label' => 'Shift by a number of hours',
            'description' => 'Adds (or subtracts) hours to a timestamp. The legacy server wrote Bogota time, UTC-5, in some periods, so 5 or -5 is the usual correction.',
            'fields' => [
                ['name' => 'column', 'label' => 'Timestamp', 'type' => 'select', 'required' => true, 'options' => TimestampColumns::options($subjectType, $subjectId, withAll: true)],
                ['name' => 'hours', 'label' => 'Hours (negative moves earlier)', 'type' => 'text', 'required' => true, 'help' => 'A whole number from -'.self::MAX_HOURS.' to '.self::MAX_HOURS.'.'],
            ],
        ];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        [$table, $id] = TimestampColumns::target($params);
        $hours = filter_var($params['hours'] ?? null, FILTER_VALIDATE_INT);

        if ($hours === false || $hours === 0 || abs($hours) > self::MAX_HOURS) {
            throw Subject::invalid('hours', 'Enter a whole number of hours, not zero, between -'.self::MAX_HOURS.' and '.self::MAX_HOURS.'.');
        }

        $row = TimestampColumns::row($table, $id);
        $changes = [];

        foreach (TimestampColumns::columns($table, $id, $params['column'] ?? null) as $column) {
            $new = TimestampColumns::parse($row[$column])->addHours($hours);
            TimestampColumns::guardBusinessDate($table, $column, $row[$column], $new);
            $changes[$column] = $new->format(TimestampColumns::FORMAT);
        }

        $writer->update($table, $id, $changes);

        return ['table' => $table, 'id' => $id, 'hours' => $hours, 'columns' => array_keys($changes)];
    }
}
