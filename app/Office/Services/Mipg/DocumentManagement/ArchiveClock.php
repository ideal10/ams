<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The day it is for the people of the entity: the application runs in UTC,
 * where a Colombian evening is already tomorrow.
 */
final class ArchiveClock
{
    /** Y-m-d. */
    public static function today(): string
    {
        return self::now()->toDateString();
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('app.user_timezone'));
    }

    /** "2026-12-22 10:00", in the time of the entity; '' for none. */
    public static function moment(?CarbonInterface $date): string
    {
        return $date?->toImmutable()->setTimezone(config('app.user_timezone'))->format('Y-m-d H:i') ?? '';
    }
}
