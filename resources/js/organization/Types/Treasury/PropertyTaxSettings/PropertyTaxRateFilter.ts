import type { SoftDeletes } from '@/shared/Types/SoftDeletes';
import type { Timestamps } from '@/shared/Types/Timestamps';

enum PropertyTaxRateFilterType {
    StratumMatches = "stratum_matches",
    PropertyTypeMatches = "property_type_matches",
    EconomicDestinationMatches = "economic_destination_matches",
    EconomicDestinationCodeMatches = "economic_destination_code_matches",
    AppraisalInCurrencyUnitRange = "appraisal_in_currency_unit_range"
}

export type PropertyTaxRateFilter = {
    id?: number;
    type: PropertyTaxRateFilterType;
    values: any[];
} & Timestamps & SoftDeletes;
