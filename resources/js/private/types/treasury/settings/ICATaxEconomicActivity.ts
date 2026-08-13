import type { Timestamps } from '@/shared/types/Timestamps';
import type { ActiveState } from '@/shared/types/ActiveState';

export type ICATaxEconomicActivity = {
    id?: number;
    code: string;
    name: string;
    rate: number;
    division_code: string | null;
    group_code: string | null;
    section_code: string | null;
    version: number;
} & Timestamps & ActiveState;
