import type { Timestamps } from '@/shared/types/Timestamps';
import type { ActiveState } from '@/shared/types/ActiveState';
import type { CurrencyUnit } from '@/private/types/treasury/settings/CurrencyUnit';

export type CurrencyUnitRange = {
    id?: number;
    name: string | null;
    start: number | null;
    end: number | null;
    unit_id?: number;
    unit?: CurrencyUnit;
} & Timestamps & ActiveState;
