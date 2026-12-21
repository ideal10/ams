<?php

namespace App\Office\Enums\Parties;

/**
 * Whether a party is a person or an organization, as Financiero's
 * `terceros.persona` says (1 legal, 2 natural).
 */
enum PersonType: string
{
    case Natural = 'natural';
    case Legal = 'legal';

    public function label(): string
    {
        return match ($this) {
            self::Natural => 'Persona natural',
            self::Legal => 'Persona jurídica',
        };
    }
}
