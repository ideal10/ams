import type { SoftDeletes } from "@/shared/Types/SoftDeletes";
import type { Timestamps } from "@/shared/Types/Timestamps";
import type { Property } from "./Property";

export type PropertyOwner = {
    id?: number;
    fiscal_year: string;
    name: string;
    document_type: string;
    document_number: string;
    order: number;
    is_main: boolean;
    property?: Property;
    property_id?: number;
} & Timestamps & SoftDeletes;
