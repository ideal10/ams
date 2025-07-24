import type { SoftDeletes } from "@/shared/Types/SoftDeletes";
import type { Timestamps } from "@/shared/Types/Timestamps";
import type { Property } from "./Property";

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
    property_id?: number;
    property_type?: any;
    property_type_id?: number;
    economic_destination_code?: any | null;
    economic_destination_code_id?: number | null;
    economic_destination?: any;
} & Timestamps & SoftDeletes;
