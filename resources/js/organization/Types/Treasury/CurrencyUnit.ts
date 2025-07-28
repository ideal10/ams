import type { Timestamps } from "@/shared/Types/Timestamps";
import type { SoftDeletes } from "@/shared/Types/SoftDeletes";
import type { CurrencyUnitValue } from "./CurrencyUnitValue";

export type CurrencyUnit = {
    id?: number;
    name: string;
    latest_value: CurrencyUnitValue | null;
} & Timestamps & SoftDeletes;
