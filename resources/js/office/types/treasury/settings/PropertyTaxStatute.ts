import type { Timestamps } from '@/shared/types/Timestamps';
import type { ActiveState } from '@/shared/types/ActiveState';

export type PropertyTaxStatute = {
    id?: number;
    name: string;
    applies_from_year: number | null;
    applies_to_year: number | null;
    applies_from_month: number | null;
    applies_to_month: number | null;
    administrative_charge: number | null;
    has_incentive_discount_on_debt: boolean;
    applies_backlog: boolean;
    interest_start_year: number | null;
    interest_start_month: number | null;
} & Timestamps & ActiveState;
