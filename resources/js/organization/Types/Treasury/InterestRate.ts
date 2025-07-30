import type { Timestamps } from '@/shared/Types/Timestamps';
import type { SoftDeletes } from '@/shared/Types/SoftDeletes';

export type InterestRate = {
    id?: number;
    applies_in_year: number;
    applies_in_month: number;
    late_rate: number;
    current_rate: number;
} & Timestamps & SoftDeletes;
