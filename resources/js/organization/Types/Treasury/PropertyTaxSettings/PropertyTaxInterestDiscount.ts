import type { Timestamps } from "@/shared/Types/Timestamps";
import type { SoftDeletes } from "@/shared/Types/SoftDeletes";

export type PropertyTaxInterestDiscount = {
    id?: number;
    value: number;
    applies_from_year: number | null;
    applies_to_year: number | null;
} & Timestamps & SoftDeletes;
