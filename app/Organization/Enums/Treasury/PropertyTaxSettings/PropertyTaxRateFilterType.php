<?php

namespace App\Organization\Enums\Treasury\PropertyTaxSettings;

use App\Organization\Callables\Treasury\PropertyTaxRateFilterCallables;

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
            self::StratumMatches => [PropertyTaxRateFilterCallables::class, 'stratumMatches'],
            self::PropertyTypeMatches => [PropertyTaxRateFilterCallables::class, 'propertyTypeMatches'],
            self::EconomicDestinationMatches => [PropertyTaxRateFilterCallables::class, 'economicDestinationMatches'],
            self::EconomicDestinationCodeMatches => [PropertyTaxRateFilterCallables::class, 'economicDestinationCodeMatches'],
            self::AppraisalInCurrencyUnitRange => [PropertyTaxRateFilterCallables::class, 'appraisalInCurrencyUnitRange'],
        };
    }
}
