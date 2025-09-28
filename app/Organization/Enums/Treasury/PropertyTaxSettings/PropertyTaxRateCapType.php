<?php

namespace App\Organization\Enums\Treasury\PropertyTaxSettings;

use App\Organization\Callables\Treasury\PropertyTaxRateFilterCallables;

enum PropertyTaxRateFilterType: string
{
    case LastAmountPercentage = 'last_amount_percentage';

    public function callable(): callable
    {
        return match ($this) {
            self::LastAmountPercentage => [PropertyTaxRateFilterCallables::class, 'last_amount_percentage'],
        };
    }
}
