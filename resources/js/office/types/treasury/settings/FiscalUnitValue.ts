import type { Timestamps } from "@/shared/types/Timestamps";
import type { SoftDeletes } from "@/shared/types/SoftDeletes";
import type { ActiveState } from "@/shared/types/ActiveState";
import type { FiscalUnit } from "@/office/types/treasury/settings/FiscalUnit";

export type FiscalUnitValue = {
    id: number;
    value: number;
    applies_in_year: number;
    fiscal_unit?: FiscalUnit;
    unit_id?: number;
} & Timestamps &
    SoftDeletes;
