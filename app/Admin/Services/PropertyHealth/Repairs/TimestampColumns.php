<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The timestamp columns the repairs may change, per table, and helpers to read
 * the row a timestamp finding points at.
 */
class TimestampColumns
{
    public const FORMAT = 'Y-m-d H:i:s';

    /** Table => columns. Only these are ever written. */
    public const COLUMNS = [
        'properties' => ['created_at', 'updated_at', 'deleted_at'],
        'property_records' => ['created_at', 'updated_at', 'deleted_at', 'paid_at', 'settled_at'],
        'property_owners' => ['created_at', 'updated_at', 'deleted_at'],
    ];

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: string, 1: string}
     */
    public static function target(array $params): array
    {
        $table = (string) ($params['subject_type'] ?? '');
        $id = (string) ($params['subject_id'] ?? '');

        if (! isset(self::COLUMNS[$table]) || $id === '') {
            throw Subject::invalid('subject_id', 'That is not a row whose timestamps this tool can correct.');
        }

        return [$table, $id];
    }

    /**
     * @return array<string, string|null>
     */
    public static function row(string $table, string $id): array
    {
        $row = DB::table($table)->where('id', $id)->first(self::COLUMNS[$table]);

        if ($row === null) {
            throw Subject::invalid('subject_id', 'This row no longer exists.');
        }

        return (array) $row;
    }

    /**
     * Select options for the columns the row has a value in.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(string $table, string $id, bool $withAll): array
    {
        $options = [];

        foreach (self::row($table, $id) as $column => $value) {
            if ($value !== null) {
                $options[] = ['value' => $column, 'label' => "{$column} ({$value})"];
            }
        }

        return $withAll && count($options) > 1 ? [['value' => 'all', 'label' => 'created_at, updated_at and deleted_at together'], ...$options] : $options;
    }

    /**
     * @return list<string> The columns a `column` parameter stands for.
     */
    public static function columns(string $table, string $id, mixed $choice): array
    {
        $row = self::row($table, $id);

        if ($choice === 'all') {
            return array_values(array_filter(['created_at', 'updated_at', 'deleted_at'], fn (string $column) => $row[$column] !== null));
        }

        if (! is_string($choice) || ! in_array($choice, self::COLUMNS[$table], true) || $row[$choice] === null) {
            throw Subject::invalid('column', 'Choose a timestamp the row has.');
        }

        return [$choice];
    }

    public static function parse(string $value): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat(self::FORMAT, $value, 'UTC');
    }

    /**
     * An owner's created_at is an IGAC calendar date: it must stay at midnight
     * and may not move to another day, or the owner changes fiscal year.
     */
    public static function guardBusinessDate(string $table, string $column, string $old, CarbonImmutable $new): void
    {
        if ($table === 'property_owners' && $column === 'created_at' && ($new->format('H:i:s') !== '00:00:00' || $new->format('Y-m-d') !== substr($old, 0, 10))) {
            throw Subject::invalid('column', "An owner's created_at is a calendar date: it must stay at 00:00:00 on the same day (the owner's fiscal year is derived from it).");
        }
    }
}
