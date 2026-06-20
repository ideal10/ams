import type { ActiveState } from '@/shared/types/ActiveState';
import type { Timestamps } from '@/shared/types/Timestamps';
import type { CurrencyUnitValue } from '@/private/types/treasury/settings/CurrencyUnitValue';

export type CurrencyUnit = {
    id?: number;
    name: string;
    latest_value?: CurrencyUnitValue | null;
    values?: Array<CurrencyUnitValue>;
} & Timestamps & ActiveState;
