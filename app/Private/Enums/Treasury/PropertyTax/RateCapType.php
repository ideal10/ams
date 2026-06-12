<?php

namespace App\Private\Enums\Treasury\PropertyTax;

use App\Private\Callables\Treasury\PropertyTax\RateCapCallables;
use App\Traits\HasEnumMaps;

enum RateCapType: string
{
    use HasEnumMaps;

    protected const LABEL_PREFIX = 'org.treasury.property_tax_rate_cap_type';

    case PREV_AMOUNT_PERCENTAGE = 'prev_amount_percentage';

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::PREV_AMOUNT_PERCENTAGE->value => self::LABEL_PREFIX.'.prev_amount_percentage',
            ],
            'callables' => [
                self::PREV_AMOUNT_PERCENTAGE->value => [RateCapCallables::class, 'prevAmountPercentage'],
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
