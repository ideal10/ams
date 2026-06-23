import type { ActiveState } from '@/shared/types/ActiveState';
import type { Timestamps } from '@/shared/types/Timestamps';
import type { FiscalUnitValue } from '@/private/types/treasury/settings/FiscalUnitValue';

export type FiscalUnit = {
    id?: number;
    name: string;
    latest_value?: FiscalUnitValue | null;
    values?: Array<FiscalUnitValue>;
} & Timestamps & ActiveState;
