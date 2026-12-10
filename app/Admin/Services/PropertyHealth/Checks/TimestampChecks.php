<?php

namespace App\Admin\Services\PropertyHealth\Checks;

use App\Admin\Services\PropertyHealth\PropertyCheck;
use App\Admin\Services\PropertyHealth\Severity;
use App\Admin\Services\PropertyHealth\SqlCheck;
use App\Private\Support\Treasury\LegacyTimestamps;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Checks on created_at / updated_at / deleted_at. The legacy system wrote
 * Bogota wall-clock time and UTC in different periods (see
 * {@see LegacyTimestamps}), so these are hints, never proof: the
 * reviewer decides what a suspicious timestamp really is.
 */
class TimestampChecks
{
    /** Tables whose own timestamps are examined. */
    private const TABLES = ['properties', 'property_records', 'property_owners'];

    /**
     * @return list<PropertyCheck>
     */
    public static function all(): array
    {
        return [
            new SqlCheck(
                'timestamps.updated-before-created', 'timestamps', Severity::Warning, 'Updated before it was created',
                [
                    'what' => 'Rows whose updated_at is earlier than their created_at.',
                    'why' => 'This cannot happen naturally. It is the typical signature of the two timestamps having been written in different timezones.',
                    'today' => 'Nothing reads the gap, but the "last changed" order is wrong.',
                    'safe_to_ignore' => 'Yes, if the exact times do not matter to you.',
                ],
                ['created_at' => 'Created', 'updated_at' => 'Updated', 'gap' => 'Gap (hours)'],
                'properties',
                fn () => self::union(fn (Builder $q) => $q->whereColumn('updated_at', '<', 'created_at')
                    ->selectRaw('TIMESTAMPDIFF(MINUTE, created_at, updated_at) / 60 as gap')),
            ),

            new SqlCheck(
                'timestamps.deleted-before-created', 'timestamps', Severity::Warning, 'Deleted before it was created',
                [
                    'what' => 'Rows whose deleted_at is earlier than their created_at.',
                    'why' => 'The row was deleted before it existed, which points at a timezone shift between the two timestamps.',
                    'today' => 'The row is hidden as deleted; the dates only matter for history.',
                    'safe_to_ignore' => 'Yes, unless you need the deletion time.',
                ],
                ['created_at' => 'Created', 'deleted_at' => 'Deleted', 'gap' => 'Gap (hours)'],
                'properties',
                fn () => self::union(fn (Builder $q) => $q->whereNotNull('deleted_at')->whereColumn('deleted_at', '<', 'created_at')
                    ->selectRaw('deleted_at, TIMESTAMPDIFF(MINUTE, created_at, deleted_at) / 60 as gap')),
            ),

            new SqlCheck(
                'timestamps.future', 'timestamps', Severity::Warning, 'Timestamps in the future',
                [
                    'what' => 'Rows created, updated or deleted more than a day from now.',
                    'why' => 'A date in the future is a timezone mistake or a bad import date.',
                    'today' => 'It makes the row look newest, so it wins "latest" lookups.',
                    'safe_to_ignore' => 'No, when the row is chosen as the newest by mistake.',
                ],
                ['created_at' => 'Created', 'updated_at' => 'Updated', 'deleted_at' => 'Deleted'],
                'properties',
                fn () => self::union(function (Builder $q) {
                    $limit = now()->addDay();

                    return $q->where(fn (Builder $when) => $when->where('created_at', '>', $limit)->orWhere('updated_at', '>', $limit)->orWhere('deleted_at', '>', $limit))
                        ->addSelect('deleted_at');
                }),
            ),

            new SqlCheck(
                'timestamps.business-date-not-midnight', 'timestamps', Severity::Info, 'Owner dates that are not at midnight',
                [
                    'what' => 'Owners whose created_at carries a time of day. An owner\'s created_at is an IGAC business date and should be exactly 00:00:00.',
                    'why' => 'A time such as 05:00:00 shows the date was shifted by a timezone conversion. Shifting it again can move the owner to the previous day, and to the previous fiscal year.',
                    'today' => 'The owner appears normally; only its year (derived from this date) is at risk.',
                    'safe_to_ignore' => 'Yes, as long as the calendar date is still correct.',
                ],
                ['cadastral_code' => 'Cadastral code', 'fiscal_year' => 'Fiscal year', 'created_at' => 'Created'],
                'property_owners',
                fn () => DB::table('property_owners as o')
                    ->join('properties as p', 'p.id', '=', 'o.property_id')
                    ->whereRaw("TIME(o.created_at) <> '00:00:00'")
                    ->select('o.id as subject_id', 'p.cadastral_code', 'o.fiscal_year', 'o.created_at'),
            ),

            new SqlCheck(
                'timestamps.era-boundary', 'timestamps', Severity::Info, 'Rows written around a legacy timezone change',
                [
                    'what' => 'Rows created within 12 hours of the two moments the legacy server changed timezone (2025-03-05 and 2026-05-09).',
                    'why' => 'The legacy system switched between Bogota time and UTC on those dates, so rows near them are the likeliest to have been converted by the wrong offset.',
                    'today' => 'Only the hour of day is affected.',
                    'safe_to_ignore' => 'Yes, unless exact times matter for these rows.',
                ],
                ['created_at' => 'Created', 'updated_at' => 'Updated'],
                'properties',
                fn () => self::union(fn (Builder $q) => $q->where(fn (Builder $when) => $when
                    ->whereBetween('created_at', ['2025-03-04 12:00:00', '2025-03-05 12:00:00'])
                    ->orWhereBetween('created_at', ['2026-05-08 12:00:00', '2026-05-09 12:00:00']))),
            ),
        ];
    }

    /**
     * The same query over each property table, one row per finding, with the
     * table name as the subject type.
     *
     * @param  Closure(Builder): Builder  $constrain  Adds the condition and any extra columns, which must be the same for every table.
     */
    private static function union(Closure $constrain): Builder
    {
        $queries = array_map(
            fn (string $table) => $constrain(DB::table($table)->select('id as subject_id', 'created_at', 'updated_at')->selectRaw('? as subject_type', [$table])),
            self::TABLES,
        );

        $union = array_shift($queries);

        foreach ($queries as $query) {
            $union->unionAll($query);
        }

        return $union;
    }
}
