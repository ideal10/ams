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
                self::STRATUM_MATCHES => self::LABEL_PREFIX.'.stratum_matches',
                self::PROPERTY_TYPE_MATCHES => self::LABEL_PREFIX.'.property_type_matches',
                self::ECONOMIC_DESTINATION_MATCHES => self::LABEL_PREFIX.'.economic_destination_matches',
                self::ECONOMIC_DESTINATION_CODE_MATCHES => self::LABEL_PREFIX.'.economic_destination_code_matches',
                self::APPRAISAL_IN_CURRENCY_UNIT_RANGE => self::LABEL_PREFIX.'.appraisal_in_currency_unit_range',
            ],
            'callables' => [
                self::STRATUM_MATCHES => [RateFilterCallables::class, 'stratumMatches'],
                self::PROPERTY_TYPE_MATCHES => [RateFilterCallables::class, 'propertyTypeMatches'],
                self::ECONOMIC_DESTINATION_MATCHES => [RateFilterCallables::class, 'economicDestinationMatches'],
                self::ECONOMIC_DESTINATION_CODE_MATCHES => [RateFilterCallables::class, 'economicDestinationCodeMatches'],
                self::APPRAISAL_IN_CURRENCY_UNIT_RANGE => [RateFilterCallables::class, 'appraisalInCurrencyUnitRange'],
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
