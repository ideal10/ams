<?php

namespace App\Organization\Enums\Treasury;

use App\Organization\Filters\PropertyTaxRateFilter;

enum PropertyTaxRateFilterType: string
{
    case StratumMatches = 'stratum_matches';
    case PropertyTypeMatches = 'property_type_matches';
    case EconomicDestinationMatches = 'economic_destination_matches';
    case EconomicDestinationCodeMatches = 'economic_destination_code_matches';
    case AppraisalInCurrencyUnitRange = 'appraisal_in_currency_unit_range';

    public function callable(): callable
    {
        return match ($this) {
            self::StratumMatches => [PropertyTaxRateFilter::class, 'stratumMatches'],
            self::PropertyTypeMatches => [PropertyTaxRateFilter::class, 'propertyTypeMatches'],
            self::EconomicDestinationMatches => [PropertyTaxRateFilter::class, 'economicDestinationMatches'],
            self::EconomicDestinationCodeMatches => [PropertyTaxRateFilter::class, 'economicDestinationCodeMatches'],
            self::AppraisalInCurrencyUnitRange => [PropertyTaxRateFilter::class, 'appraisalInCurrencyUnitRange'],
        };
    }
}
