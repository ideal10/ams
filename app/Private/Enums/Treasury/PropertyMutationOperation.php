<?php

namespace App\Private\Enums\Treasury;

/**
 * What a property mutation line does to its cadastral code and fiscal year, after
 * the IGAC resolution "C" (cancela) and "I" (inscribe) lines. Replacing a year's
 * data takes one line of each for the same code and year; cancellations are
 * applied before inscriptions.
 */
enum PropertyMutationOperation: string
{
    case CANCEL = 'cancel';
    case INSCRIBE = 'inscribe';

    public function label(): string
    {
        return match ($this) {
            self::CANCEL => 'Cancela',
            self::INSCRIBE => 'Inscribe',
        };
    }
}
