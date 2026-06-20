import type { Timestamps } from "@/shared/types/Timestamps";
import type { ActiveState } from "@/shared/types/ActiveState";
import type { CurrencyUnit } from "@/private/types/treasury/settings/CurrencyUnit";

export type CurrencyUnitValue = {
    id?: number;
    value: number;
    applies_in_year: number;
    currency_unit?: CurrencyUnit;
    unit_id?: number;
} & Timestamps &
    SoftDeletes;
