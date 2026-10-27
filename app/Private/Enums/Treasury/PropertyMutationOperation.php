<?php

namespace App\Private\Enums\Treasury;

/**
 * What a property mutation line does to its cadastral code and fiscal year, after
 * the IGAC resolution "C" (cancela) and "I" (inscribe) lines.
 */
enum PropertyMutationOperation: string
{
    case CANCEL_INSCRIBE = 'cancel_inscribe';
    case CANCEL = 'cancel';
    case INSCRIBE = 'inscribe';

    public function label(): string
    {
        return match ($this) {
            self::CANCEL_INSCRIBE => 'Cancela / Inscribe',
            self::CANCEL => 'Cancela',
            self::INSCRIBE => 'Inscribe',
        };
    }

    public function cancels(): bool
    {
        return $this !== self::INSCRIBE;
    }

    public function inscribes(): bool
    {
        return $this !== self::CANCEL;
    }
}
