<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * What a concept's rate is applied to. `ACTIVITY_TAX` is lines 17 + 19 (the
 * activities' tax and the Ley 56 tax), `ICA_TAX` is line 20 once its concept
 * is worked out, `FINANCIAL_UNITS` the number of financial units declared,
 * `FIXED` a flat amount (the rate itself).
 */
enum ConceptBase: string
{
    case TAXABLE_INCOME = 'taxable_income';
    case ACTIVITY_TAX = 'activity_tax';
    case ICA_TAX = 'ica_tax';
    case FINANCIAL_UNITS = 'financial_units';
    case FIXED = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::TAXABLE_INCOME => 'Ingresos gravables (renglón 16)',
            self::ACTIVITY_TAX => 'Impuesto de las actividades (renglones 17 + 19)',
            self::ICA_TAX => 'Impuesto de industria y comercio (renglón 20)',
            self::FINANCIAL_UNITS => 'Unidades financieras',
            self::FIXED => 'Valor fijo',
        };
    }
}
