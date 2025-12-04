import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';

export type PropertyType = {
    id?: number;
    name: string;
    code: string;
} & Timestamps & SoftDeletes;
