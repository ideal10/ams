import type { Timestamps } from '@/shared/types/Timestamps';
import type { ActiveState } from '@/shared/types/ActiveState';
import type { FiscalUnit } from '@/private/types/treasury/settings/FiscalUnit';

export type FiscalUnitRange = {
    id?: number;
    name: string | null;
    start: number | null;
    end: number | null;
    unit_id?: number;
    unit?: FiscalUnit;
} & Timestamps & ActiveState;
