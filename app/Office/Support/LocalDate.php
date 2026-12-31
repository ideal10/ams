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
        return CarbonImmutable::instance($instant)->setTimezone(self::timezone())->format('Y-m-d');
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
