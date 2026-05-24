import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyType } from '@/private/types/treasury/settings/PropertyType';

export type PropertyRecord = {
    id?: number;
    fiscal_year: string;
    address: string;
    appraisal_value: number;
    stratum: number;
    hectares: number | null;
    square_meters: number | null;
    built_area: number | null;
    property?: Property;
    property_type?: PropertyType;
    economic_destination_code?: any | null;
    property_id?: number;
    property_type_id?: number;
    economic_destination_code_id?: number | null;
} & Timestamps & SoftDeletes;
