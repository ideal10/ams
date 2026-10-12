<?php

namespace App\Private\Support\Treasury;

use Illuminate\Support\Carbon;

/**
 * Reads the timestamps of the v0.1 databases.
 *
 * v0.1 did not store them in one timezone. Its server wrote Bogota wall-clock time until a server
 * migration on the night of 2025-03-04/05, true UTC from then until the move to Docker (no write exists
 * between 2026-05-08 22:24 and 2026-05-13 13:01, and the cut-off used here is 2026-05-09 00:00), and
 * Bogota wall-clock again afterwards. v0.2 stores UTC, so a value from the first or last era is read as
 * Bogota time and converted, and a value from the middle era is kept. The rest of the application
 * never needs this: it exists for the DFU import.
 */
class LegacyTimestamps
{
    private const UTC_FROM = '2025-03-05 00:00:00';

    private const UTC_UNTIL = '2026-05-09 00:00:00';

    private const FORMAT = 'Y-m-d H:i:s';

    /**
     * Convert a v0.1 event timestamp (created_at, updated_at, deleted_at, ...) to UTC. A row can carry
     * its own proven offset (see invoiceOffsetHours()); otherwise the era the value falls in decides.
     * With `$fallbackToNow` an absent value becomes now(), otherwise null.
     */
    public static function event(mixed $value, bool $fallbackToNow = true, ?int $offsetHours = null): mixed
    {
        if ($value === null || $value === '') {
            return $fallbackToNow ? now() : null;
        }

        $stored = Carbon::parse($value, 'UTC');

        if ($offsetHours !== null) {
            return $stored->copy()->addHours($offsetHours)->format(self::FORMAT);
        }

        return self::isUtcEra($stored)
            ? $stored->format(self::FORMAT)
            : Carbon::parse($stored->format(self::FORMAT), 'America/Bogota')->utc()->format(self::FORMAT);
    }

    /**
     * IGAC business dates (an owner's or a record's `created_at`) are dates, written as local midnight
     * in any era, so a timezone conversion would move them to the previous day (and fiscal year).
     */
    public static function businessDate(mixed $value): mixed
    {
        return $value === null || $value === '' ? now() : Carbon::parse($value, 'UTC')->format('Y-m-d').' 00:00:00';
    }

    /**
     * An invoice proves its own offset: when `pague_hasta` is "the moment it was generated" (a true UTC
     * instant), its distance from `created_at`, modulo a day, is the offset (0 or +/-5h) this row was
     * written with. Returns that offset only when it differs from the era's standard, and null when the
     * deadline is an end of day or midnight (no witness) or the distance is not a whole 5h/0h.
     */
    public static function invoiceOffsetHours(mixed $createdAt, mixed $paidUntil): ?int
    {
        $witness = is_string($paidUntil) && self::bogotaTime($paidUntil) !== null ? Carbon::parse($paidUntil)->utc() : null;

        if ($witness === null || $createdAt === null) {
            return null;
        }

        $time = $witness->format('H:i:s');
        if ($time === '04:59:59' || $time === '05:00:00' || $time === '23:59:59') {
            return null;
        }

        $stored = Carbon::parse($createdAt, 'UTC');
        $standard = self::isUtcEra($stored) ? 0 : 5;
        $secondsOfDay = fn (Carbon $date) => $date->hour * 3600 + $date->minute * 60 + $date->second;

        foreach ([0, 5, -5] as $offset) {
            $difference = ($secondsOfDay($witness) - $secondsOfDay($stored) - $offset * 3600) % 86400;
            $difference = min(abs($difference), 86400 - abs($difference));

            if ($difference <= 240) {
                return $offset === $standard ? null : $offset;
            }
        }

        return null;
    }

    /**
     * Parse a v0.1 ISO-8601 timestamp (it carries its own offset: `Z` or `-05:00`) and express it in
     * Bogota local time, the zone the municipalities' deadlines are defined in. Null when the value
     * is empty or not a real date (v0.1 wrote impossible days such as April 31st).
     */
    public static function bogotaTime(mixed $iso): ?Carbon
    {
        if (! is_string($iso) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})T/', $iso, $date) || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
            return null;
        }

        return Carbon::parse($iso)->setTimezone('America/Bogota');
    }

    /**
     * v0.1's `pague_hasta` is an instant, often 04:59:59Z, which is 23:59:59 of the *previous* day in
     * Bogota. The deadline is the end of the Bogota day it falls on, stored the way v0.2 stores
     * deadlines (a date at 23:59:59, see PropertyTaxDueDateResolver).
     */
    public static function deadlineDay(mixed $iso): ?string
    {
        return self::bogotaTime($iso)?->endOfDay()->format(self::FORMAT);
    }

    /**
     * v0.1 certificates ran to the end of the year, written either as `...-12-31T23:59:59-05:00` or
     * as the same instant in UTC (`...-01-01T04:59:59Z`, which reads as the next year). Both end at
     * 23:59:59 Bogota time on the last day, so both are stored as that wall-clock time.
     */
    public static function validUntil(mixed $iso): ?string
    {
        $local = self::bogotaTime($iso);

        if ($local === null) {
            return is_string($iso) && $iso !== '' ? $iso : null;
        }

        return ($local->hour === 23 && $local->minute === 59 ? $local->endOfDay() : $local)->format(self::FORMAT);
    }

    private static function isUtcEra(Carbon $stored): bool
    {
        return $stored->gte(self::UTC_FROM) && $stored->lt(self::UTC_UNTIL);
    }
}
