<?php

namespace App\Private\Enums\Treasury\PropertyTax;

use App\Private\Callables\Treasury\PropertyTax\ConceptCapCallables;
use App\Traits\HasEnumMaps;

enum ConceptCapType: string
{
    use HasEnumMaps;

    protected const LABEL_PREFIX = 'private.treasury.property_tax_rate_cap_type';

    case PREV_AMOUNT_PERCENTAGE = 'prev_amount_percentage';
    case PREV_AMOUNT_PERCENTAGE_INCREASE = 'prev_amount_percentage_increase';
    case LAW44_OF_1990 = 'law44_of_1990';
    case LAW1995_OF_2019 = 'law1995_of_2019';

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::PREV_AMOUNT_PERCENTAGE->value => self::LABEL_PREFIX.'.prev_amount_percentage',
                self::PREV_AMOUNT_PERCENTAGE_INCREASE->value => self::LABEL_PREFIX.'.prev_amount_percentage_increase',
                self::LAW44_OF_1990->value => self::LABEL_PREFIX.'.law44_of_1990',
                self::LAW1995_OF_2019->value => self::LABEL_PREFIX.'.law1995_of_2019',
            ],
            'callables' => [
                self::PREV_AMOUNT_PERCENTAGE->value => [ConceptCapCallables::class, 'prevAmountPercentage'],
                self::PREV_AMOUNT_PERCENTAGE_INCREASE->value => [ConceptCapCallables::class, 'prevAmountPercentageIncrease'],
                self::LAW44_OF_1990->value => [ConceptCapCallables::class, 'law44of1990'],
                self::LAW1995_OF_2019->value => [ConceptCapCallables::class, 'law1995of2019'],
            ],
        ];
    }

    public function label(): string
    {
        return __($this->map('labels'));
    }

    public function callable(): callable
    {
        return $this->map('callables');
    }
}
