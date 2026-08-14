<?php

namespace App\Private\Enums\Treasury\ICATax;

use App\Traits\HasEnumMaps;

/**
 * Mirrors legacy `tesoindustria.tipcalculo`: automatic mode derives every
 * value from the taxable base and activity rates; manual mode accepts
 * user-entered totals as-is (see teso-industria.php's `tpcalculo` branch).
 */
enum DeclarationCalculationMode: string
{
    use HasEnumMaps;

    protected const LABEL_PREFIX = 'private.treasury.ica_tax_declaration_calculation_mode';

    case AUTOMATIC = 'automatic';
    case MANUAL = 'manual';

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::AUTOMATIC->value => self::LABEL_PREFIX.'.automatic',
                self::MANUAL->value => self::LABEL_PREFIX.'.manual',
            ],
        ];
    }

    public function label(): string
    {
        return __($this->map('labels'));
    }
}
