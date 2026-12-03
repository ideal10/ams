<?php

namespace App\Office\Enums\Treasury\Ledger;

/**
 * The tax a taxpayer account keeps the balance of. A taxpayer has one account
 * per tax.
 */
enum TaxType: string
{
    case PROPERTY_TAX = 'property_tax';
    case ICA = 'ica';

    public function label(): string
    {
        return match ($this) {
            self::PROPERTY_TAX => 'Impuesto predial',
            self::ICA => 'Industria y comercio',
        };
    }
}
