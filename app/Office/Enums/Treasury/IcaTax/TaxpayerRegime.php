<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * Legacy `tipo_matricula`: 1 común (ordinary), 2 simple.
 */
enum TaxpayerRegime: string
{
    case ORDINARY = 'ordinary';
    case SIMPLE = 'simple';

    public function label(): string
    {
        return match ($this) {
            self::ORDINARY => 'Ordinario',
            self::SIMPLE => 'Régimen SIMPLE',
        };
    }
}
