import type { Timestamps } from '@/shared/Types/Timestamps';
import type { SoftDeletes } from '@/shared/Types/SoftDeletes';

export type PropertyTaxRateSetting = {
    id?: number;
    type: string;
    value: number;
    min_value: number | null;
    divisor: number;
    applies_from_year: number;
    applies_to_year: number | null;
    applies_from_month: number | null;
    applies_to_month: number | null;
    statute?: any;
    filter?: any | null;
    parent?: PropertyTaxRateSetting | null;
} & Timestamps & SoftDeletes;
