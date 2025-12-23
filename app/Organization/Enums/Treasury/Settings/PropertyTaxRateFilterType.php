<?php

namespace App\Organization\Enums\Treasury\Settings;

use App\Traits\HasEnumMaps;
use App\Organization\Callables\Treasury\PropertyTaxRateFilterCallables;

enum PropertyTaxRateFilterType: string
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
                self::STRATUM_MATCHES => [PropertyTaxRateFilterCallables::class, 'stratumMatches'],
                self::PROPERTY_TYPE_MATCHES => [PropertyTaxRateFilterCallables::class, 'propertyTypeMatches'],
                self::ECONOMIC_DESTINATION_MATCHES => [PropertyTaxRateFilterCallables::class, 'economicDestinationMatches'],
                self::ECONOMIC_DESTINATION_CODE_MATCHES => [PropertyTaxRateFilterCallables::class, 'economicDestinationCodeMatches'],
                self::APPRAISAL_IN_CURRENCY_UNIT_RANGE => [PropertyTaxRateFilterCallables::class, 'appraisalInCurrencyUnitRange'],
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
