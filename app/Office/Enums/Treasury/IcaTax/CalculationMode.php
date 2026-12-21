<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * Legacy `tpcalculo`: automatic derives lines 16 to 23 from the income and
 * activities; manual takes lines 20, 21 and 23 as typed, with no minimum.
 */
enum CalculationMode: string
{
    case AUTOMATIC = 'automatic';
    case MANUAL = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::AUTOMATIC => 'Automático',
            self::MANUAL => 'Manual',
        };
    }
}
