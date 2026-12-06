import type { Timestamps } from "@/shared/types/Timestamps";
import type { ActiveState } from "@/shared/types/ActiveState";

export type PropertyTaxInterestDiscount = {
    id?: number;
    value: number;
    applies_from_year: number | null;
    applies_to_year: number | null;
} & Timestamps & ActiveState;
