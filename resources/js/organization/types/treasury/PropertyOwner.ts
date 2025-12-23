import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { Property } from '@/organization/types/treasury/Property';

export type PropertyOwner = {
    id?: number;
    fiscal_year: string;
    name: string;
    identification_type: string;
    identification_number: string;
    order: number;
    is_main: boolean;
    property?: Property;
    property_id?: number;
} & Timestamps & SoftDeletes;
