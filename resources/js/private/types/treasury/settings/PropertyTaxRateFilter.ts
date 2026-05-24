import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyTaxRateFilterType } from '@/private/types/treasury/settings/PropertyTaxRateFilterType';

export type PropertyTaxRateFilter = {
    id?: number;
    type: PropertyTaxRateFilterType;
    values: any[];
} & Timestamps & SoftDeletes;
