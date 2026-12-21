<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * Legacy `tesorepresentantesecundario.tipo`.
 */
enum RepresentativeRole: string
{
    case PRINCIPAL = 'principal';
    case ALTERNATE = 'alternate';
    case HOLDER = 'holder';

    public function label(): string
    {
        return match ($this) {
            self::PRINCIPAL => 'Principal',
            self::ALTERNATE => 'Suplente',
            self::HOLDER => 'Poseedor',
        };
    }
}
