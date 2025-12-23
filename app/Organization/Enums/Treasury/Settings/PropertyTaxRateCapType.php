<?php

namespace App\Organization\Enums\Treasury\Settings;

use App\Traits\HasEnumMaps;
use App\Organization\Callables\Treasury\PropertyTaxRateCapCallables;

enum PropertyTaxRateCapType: string
{
    use HasEnumMaps;

    protected const LABEL_PREFIX = 'org.treasury.property_tax_rate_cap_type';

    case LAST_AMOUNT_PERCENTAGE = 'last_amount_percentage';

    protected function maps(): array
    {
        return [
            'labels' => [
                self::LAST_AMOUNT_PERCENTAGE => self::LABEL_PREFIX.'.last_amount_percentage',
            ],
            'callables' => [
                self::LAST_AMOUNT_PERCENTAGE => [PropertyTaxRateCapCallables::class, 'lastAmountPercentage'],
            ],
        ];
    }

    public function label(): string
    {
        return $this->map('labels');
    }

    public function callable(): callable
    {
        return $this->map('callables');
    }
}
