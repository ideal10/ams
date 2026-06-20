import type { Timestamps } from '@/shared/types/Timestamps';
import type { ActiveState } from '@/shared/types/ActiveState';

export type InterestRate = {
    id?: number;
    applies_in_year: number;
    applies_in_month: number;
    late_rate: number;
    current_rate: number;
} & Timestamps & ActiveState;
