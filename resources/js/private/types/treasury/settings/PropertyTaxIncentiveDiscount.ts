import type { Timestamps } from "@/shared/types/Timestamps";
import type { ActiveState } from "@/shared/types/ActiveState";

export type PropertyTaxIncentiveDiscount = {
    id?: number;
    value: number;
    applies_from_month: number;
    applies_to_month: number;
    applies_from_year: number;
    applies_to_year: number | null;
} & Timestamps & ActiveState;
