<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * What a sanction rule's rate is applied to.
 */
enum SanctionBase: string
{
    /** Line 25, the total tax. */
    case TOTAL_TAX = 'total_tax';
    /** Line 8, gross income, for a return with no tax. */
    case GROSS_INCOME = 'gross_income';
    /** The higher balance a correction yields against the version it replaces. */
    case CORRECTION_DIFFERENCE = 'correction_difference';
    /** The rate itself, as an amount. */
    case FIXED = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::TOTAL_TAX => 'Total impuesto a cargo (renglón 25)',
            self::GROSS_INCOME => 'Ingresos brutos (renglón 8)',
            self::CORRECTION_DIFFERENCE => 'Mayor valor a pagar de la corrección',
            self::FIXED => 'Valor fijo',
        };
    }
}
