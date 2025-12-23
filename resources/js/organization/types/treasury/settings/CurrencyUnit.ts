import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { CurrencyUnitValue } from '@/organization/types/treasury/settings/CurrencyUnitValue';

export type CurrencyUnit = {
    id?: number;
    name: string;
    latest_value?: CurrencyUnitValue | null;
    values?: Array<CurrencyUnitValue>;
} & Timestamps & SoftDeletes;
