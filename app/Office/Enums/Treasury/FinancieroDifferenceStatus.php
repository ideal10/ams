<?php

namespace App\Office\Enums\Treasury;

/**
 * Where a difference with Financiero stands. `APPROVED` has its repair on the
 * way, and is `REPAIRED` once that message goes through. `GONE` was not seen
 * again by a later comparison. `DISMISSED` was looked at by staff, and comes
 * back only if it changes.
 */
enum FinancieroDifferenceStatus: string
{
    case OPEN = 'open';
    case APPROVED = 'approved';
    case REPAIRED = 'repaired';
    case DISMISSED = 'dismissed';
    case GONE = 'gone';

    /** @var list<self> The ones a comparison still follows. */
    public const array FOLLOWED = [self::OPEN, self::APPROVED, self::DISMISSED];

    public function label(): string
    {
        return match ($this) {
            self::OPEN => 'Abierta',
            self::APPROVED => 'Corrección en curso',
            self::REPAIRED => 'Corregida',
            self::DISMISSED => 'Descartada',
            self::GONE => 'Ya no existe',
        };
    }
}
