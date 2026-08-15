import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyTaxConceptCapType } from '@/private/types/treasury/settings/PropertyTaxConceptCapType';

export type PropertyTaxConceptCap = {
    id?: number;
    type: PropertyTaxConceptCapType;
    values: number[];
    priority: number;
} & Timestamps & SoftDeletes;
