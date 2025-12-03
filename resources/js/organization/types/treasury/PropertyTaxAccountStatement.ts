import type { Timestamps } from '@/shared/Types/Timestamps';
import type { SoftDeletes } from '@/shared/Types/SoftDeletes';

export type PropertyTaxAccountStatement = {
    id?: number;
    years: Array<number>;
    valid_before?: string;
    ip?: string;
} & Timestamps & SoftDeletes;
