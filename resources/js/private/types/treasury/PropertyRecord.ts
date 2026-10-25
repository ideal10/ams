import type { Timestamps } from "@/shared/types/Timestamps";
import type { SoftDeletes } from "@/shared/types/SoftDeletes";
import type { Property } from "@/private/types/treasury/Property";
import type { PropertyType } from "@/private/types/treasury/settings/PropertyType";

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
    economic_destination?: { id: number; name: string } | null;
    economic_destination_code?: string | null;
    property_id?: number;
    property_type_id?: number;
    economic_destination_id?: number | null;
    paid_at?: string | null;
    settled_at?: string | null;
    settled_by_type?: string | null;
    settled_by_id?: string | null;
} & Timestamps &
    SoftDeletes;
