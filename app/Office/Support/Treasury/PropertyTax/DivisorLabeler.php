<?php

namespace App\Office\Support\Treasury\PropertyTax;

class DivisorLabeler
{
    public static function label(?float $divisor): ?string
    {
        if ($divisor === null) {
            return null;
        }

        $key = str_replace('.', '_', number_format($divisor, 2, '.', ''));

        return __("office.treasury.property_tax_rate_setting_divisor.{$key}");
    }
}
