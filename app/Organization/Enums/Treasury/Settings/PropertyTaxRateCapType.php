<?php

namespace App\Organization\Enums\Treasury\Settings;

use App\Traits\HasEnumMaps;
use App\Organization\Callables\Treasury\PropertyTaxRateCapCallables;

enum PropertyTaxRateCapType: string
{
    use HasEnumMaps;

    protected const LABEL_PREFIX = 'org.treasury.property_tax_rate_cap_type';

    case PREV_AMOUNT_PERCENTAGE = 'prev_amount_percentage';

    protected function maps(): array
    {
        return [
            'labels' => [
                self::PREV_AMOUNT_PERCENTAGE => self::LABEL_PREFIX.'.prev_amount_percentage',
            ],
            'callables' => [
                self::PREV_AMOUNT_PERCENTAGE => [PropertyTaxRateCapCallables::class, 'prevAmountPercentage'],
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
