<?php

namespace App\Private\Support\Treasury\PropertyTax;

class DivisorLabeler
{
    public static function label(?float $divisor): ?string
    {
        if ($divisor === null) {
            return null;
        }

        $key = str_replace('.', '_', number_format($divisor, 2, '.', ''));

        return __("private.treasury.property_tax_rate_setting_divisor.{$key}");
    }
}
