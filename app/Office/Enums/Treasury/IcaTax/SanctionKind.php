<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * When a sanction rule applies on its own: late filing (art. 641 ET),
 * correction (art. 644 ET) or never (`OTHER`, which staff add by hand).
 */
enum SanctionKind: string
{
    case LATE_FILING = 'late_filing';
    case CORRECTION = 'correction';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::LATE_FILING => 'Extemporaneidad',
            self::CORRECTION => 'Corrección',
            self::OTHER => 'Otra',
        };
    }
}
