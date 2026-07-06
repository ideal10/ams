import type { Timestamps } from '@/shared/types/Timestamps';
import type { ActiveState } from '@/shared/types/ActiveState';
import type { PropertyTaxStatute } from '@/private/types/treasury/settings/PropertyTaxStatute';
import type { PropertyTaxRateFilter } from '@/private/types/treasury/settings/PropertyTaxRateFilter';
import type { PropertyTaxRateCap } from '@/private/types/treasury/settings/PropertyTaxRateCap';

export type PropertyTaxRateSetting = {
    id?: number;
    type: string;
    value: number;
    min_value: number | null;
    divisor: number | null;
    applies_from_year: number;
    applies_to_year: number | null;
    applies_from_month: number;
    applies_to_month: number | null;
    has_incentive_discount: boolean;
    has_interest: boolean;
    has_interest_discount: boolean;
    statute_id: number;
    filter_ids: number[];
    cap_ids: number[];
    parent_rate_id: number | null;
    statute?: PropertyTaxStatute;
    filters?: PropertyTaxRateFilter[];
    caps?: PropertyTaxRateCap[];
    parent?: PropertyTaxRateSetting | null;
} & Timestamps & ActiveState;
