import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';

export type PropertyTaxAccountStatement = {
    id?: number;
    years: Array<number>;
    valid_before?: string;
    ip?: string;
} & Timestamps & SoftDeletes;
