import type { Timestamps } from "@/shared/Types/Timestamps";
import type { SoftDeletes } from "@/shared/Types/SoftDeletes";

export type PropertyTaxIncentiveDiscount = {
    id?: number;
    value: number;
    applies_from_month: number;
    applies_to_month: number;
    applies_from_year: number;
    applies_to_year: number | null;
} & Timestamps & SoftDeletes;
