<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * The ICA returns AMS takes. The annual return is the national single form
 * (formulario único nacional); the withholding returns and the SIMPLE regime
 * are filed by period.
 */
enum FormType: string
{
    case ANNUAL = 'annual';
    case WITHHOLDING = 'withholding';
    case SELF_WITHHOLDING = 'self_withholding';
    case SIMPLE = 'simple';

    public function isPeriodic(): bool
    {
        return $this !== self::ANNUAL;
    }

    public function label(): string
    {
        return match ($this) {
            self::ANNUAL => 'Declaración anual',
            self::WITHHOLDING => 'Retención (ReteICA)',
            self::SELF_WITHHOLDING => 'Autorretención',
            self::SIMPLE => 'Régimen SIMPLE',
        };
    }
}
