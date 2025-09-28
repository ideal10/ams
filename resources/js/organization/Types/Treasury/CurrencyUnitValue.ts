import type { Timestamps } from '@/shared/Types/Timestamps';
import type { SoftDeletes } from '@/shared/Types/SoftDeletes';
import type { CurrencyUnit } from './CurrencyUnit';

export type CurrencyUnitValue = {
    id?: number;
    value: number;
    applies_in_year: number;
    currency_unit?: CurrencyUnit;
    currency_unit_id?: number;
} & Timestamps & SoftDeletes;
