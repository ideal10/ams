import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyTaxStatute } from '@/private/types/treasury/settings/PropertyTaxStatute';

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
    filter_id: number | null;
    parent_rate_id: number | null;
    statute?: PropertyTaxStatute;
    parent?: PropertyTaxRateSetting | null;
} & Timestamps & SoftDeletes;
