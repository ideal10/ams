<?php

namespace App\Services\Pdf;

use Carbon\CarbonInterface;

/**
 * Formats the dates PDF documents print in the users' timezone
 * (config app.user_timezone) instead of the UTC they are stored in.
 */
final class DocumentDate
{
    public static function format(?CarbonInterface $date, string $format = 'd/m/Y'): string
    {
        return $date?->copy()->setTimezone(config('app.user_timezone'))->format($format) ?? '';
    }

    /**
     * A calendar date with no time of day (a `date` cast, stored as midnight
     * UTC), printed as stored: converting it to the users' timezone would
     * move it to the day before.
     */
    public static function day(?CarbonInterface $date, string $format = 'd/m/Y'): string
    {
        return $date?->format($format) ?? '';
    }

    /**
     * A long Spanish date, e.g. "4 de diciembre de 2026".
     */
    public static function long(?CarbonInterface $date): string
    {
        return $date?->copy()->setTimezone(config('app.user_timezone'))->locale('es')->isoFormat('D [de] MMMM [de] YYYY') ?? '';
    }
}
