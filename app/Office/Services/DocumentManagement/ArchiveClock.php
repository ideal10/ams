<?php

namespace App\Office\Services\DocumentManagement;

use Carbon\CarbonImmutable;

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
}
