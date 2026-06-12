<?php

namespace App\Private\Enums\Treasury\PropertyTax;

use App\Private\Callables\Treasury\PropertyTax\RateFilterCallables;
use App\Traits\HasEnumMaps;

enum RateFilterType: string
{
    use HasEnumMaps;

    protected const LABEL_PREFIX = 'org.treasury.property_tax_rate_filter_type';

    case STRATUM_MATCHES = 'stratum_matches';
    case PROPERTY_TYPE_MATCHES = 'property_type_matches';
    case ECONOMIC_DESTINATION_MATCHES = 'economic_destination_matches';
    case ECONOMIC_DESTINATION_CODE_MATCHES = 'economic_destination_code_matches';
    case APPRAISAL_IN_CURRENCY_UNIT_RANGE = 'appraisal_in_currency_unit_range';

    protected static function maps(): array
    {
        return [
            'labels' => [
                static::STRATUM_MATCHES => static::LABEL_PREFIX.'.stratum_matches',
                static::PROPERTY_TYPE_MATCHES => static::LABEL_PREFIX.'.property_type_matches',
                static::ECONOMIC_DESTINATION_MATCHES => static::LABEL_PREFIX.'.economic_destination_matches',
                static::ECONOMIC_DESTINATION_CODE_MATCHES => static::LABEL_PREFIX.'.economic_destination_code_matches',
                static::APPRAISAL_IN_CURRENCY_UNIT_RANGE => static::LABEL_PREFIX.'.appraisal_in_currency_unit_range',
            ],
            'callables' => [
                static::STRATUM_MATCHES => [RateFilterCallables::class, 'stratumMatches'],
                static::PROPERTY_TYPE_MATCHES => [RateFilterCallables::class, 'propertyTypeMatches'],
                static::ECONOMIC_DESTINATION_MATCHES => [RateFilterCallables::class, 'economicDestinationMatches'],
                static::ECONOMIC_DESTINATION_CODE_MATCHES => [RateFilterCallables::class, 'economicDestinationCodeMatches'],
                static::APPRAISAL_IN_CURRENCY_UNIT_RANGE => [RateFilterCallables::class, 'appraisalInCurrencyUnitRange'],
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
