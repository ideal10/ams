<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Support\LocalDate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The day and the time of the people of the entity (`LocalDate`), as the
 * module reads and writes them.
 */
final class ArchiveClock
{
    /** Y-m-d. */
    public static function today(): string
    {
        return LocalDate::today();
    }

    public static function now(): CarbonImmutable
    {
        return LocalDate::at();
    }

    /** "2026-12-22 10:00", in the time of the entity; '' for none. */
    public static function moment(?CarbonInterface $date): string
    {
        return $date === null ? '' : LocalDate::at($date)->format('Y-m-d H:i');
    }
}
