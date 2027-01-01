<?php

namespace App\Office\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;

/**
 * Calendar days where the entity is (config app.user_timezone), out of
 * instants stored in UTC. Between 19:00 and midnight in Bogotá, UTC is
 * already on the next day, and on the next year on 31 December.
 *
 * Only for instants: a date with no time of day (a `date` cast) already is
 * the day it says.
 */
final class LocalDate
{
    /**
     * An instant (now when none is given) on the entity's clock, to read its
     * year, month or day. A query takes its bounds from startOfDay(),
     * endOfDay() or range(): it would write this one as if it were in UTC.
     */
    public static function at(?DateTimeInterface $instant = null): CarbonImmutable
    {
        return CarbonImmutable::instance($instant ?? now())->setTimezone(self::timezone());
    }

    /**
     * Today, as `Y-m-d`.
     */
    public static function today(): string
    {
        return self::of(now());
    }

    /**
     * The day an instant falls on, as `Y-m-d`.
     */
    public static function of(DateTimeInterface $instant): string
    {
        return self::at($instant)->format('Y-m-d');
    }

    /**
     * The instant a date or time written on the entity's clock stands for (a
     * bare day is its first instant), in the application's timezone.
     */
    public static function parse(string $value): CarbonInterface
    {
        return CarbonImmutable::parse($value, self::timezone())->setTimezone(config('app.timezone'));
    }

    /**
     * The instant a day (`Y-m-d`; today when none is given) begins, in the application's timezone.
     */
    public static function startOfDay(?string $day = null): CarbonInterface
    {
        return self::day($day)->startOfDay()->setTimezone(config('app.timezone'));
    }

    /**
     * The last instant of a day (`Y-m-d`; today when none is given), in the application's timezone.
     */
    public static function endOfDay(?string $day = null): CarbonInterface
    {
        return self::day($day)->endOfDay()->setTimezone(config('app.timezone'));
    }

    /**
     * The instants between which both days and everything in between fall, for a `whereBetween`.
     *
     * @return array{CarbonInterface, CarbonInterface}
     */
    public static function range(string $from, string $to): array
    {
        return [self::startOfDay($from), self::endOfDay($to)];
    }

    private static function day(?string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day ?? self::today(), self::timezone());
    }

    private static function timezone(): string
    {
        return config('app.user_timezone');
    }
}
