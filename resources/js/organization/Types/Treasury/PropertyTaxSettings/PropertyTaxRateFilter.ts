import type { Timestamps } from '@/shared/Types/Timestamps';
import type { SoftDeletes } from '@/shared/Types/SoftDeletes';
import type { PropertyTaxRateFilterType } from './PropertyTaxRateFilterType';

export type PropertyTaxRateFilter = {
    id?: number;
    type: PropertyTaxRateFilterType;
    values: any[];
} & Timestamps & SoftDeletes;
