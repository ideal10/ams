import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyTaxConceptRateFilterType } from '@/private/types/treasury/settings/PropertyTaxConceptRateFilterType';

export type PropertyTaxConceptRateFilter = {
    id?: number;
    type: PropertyTaxConceptRateFilterType;
    values: any[];
} & Timestamps & SoftDeletes;
