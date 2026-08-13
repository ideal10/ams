import type { Timestamps } from '@/shared/types/Timestamps';
import type { ActiveState } from '@/shared/types/ActiveState';

export type ICATaxSanction = {
    id?: number;
    name: string;
    rate: number;
    legacy_sanction_id: string | null;
} & Timestamps & ActiveState;
