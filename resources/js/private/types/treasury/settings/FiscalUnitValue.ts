import type { Timestamps } from "@/shared/types/Timestamps";
import type { ActiveState } from "@/shared/types/ActiveState";
import type { FiscalUnit } from "@/private/types/treasury/settings/FiscalUnit";

export type FiscalUnitValue = {
    id?: number;
    value: number;
    applies_in_year: number;
    fiscal_unit?: FiscalUnit;
    unit_id?: number;
} & Timestamps &
    SoftDeletes;
