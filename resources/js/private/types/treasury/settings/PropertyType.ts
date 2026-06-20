import type { Timestamps } from '@/shared/types/Timestamps';
import type { ActiveState } from '@/shared/types/ActiveState';

export type PropertyType = {
    id?: number;
    name: string;
    code: string;
} & Timestamps & ActiveState;
