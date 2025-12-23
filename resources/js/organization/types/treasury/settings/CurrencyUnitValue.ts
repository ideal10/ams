import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { CurrencyUnit } from '@/organization/types/treasury/settings/CurrencyUnit';

export type CurrencyUnitValue = {
    id?: number;
    value: number;
    applies_in_year: number;
    currency_unit?: CurrencyUnit;
    currency_unit_id?: number;
} & Timestamps & SoftDeletes;
