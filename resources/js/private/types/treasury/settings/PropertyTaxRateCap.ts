import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyTaxRateCapType } from '@/private/types/treasury/settings/PropertyTaxRateCapType';

export type PropertyTaxRateCap = {
    id?: number;
    type: PropertyTaxRateCapType;
    values: number[];
    priority: number;
} & Timestamps & SoftDeletes;
