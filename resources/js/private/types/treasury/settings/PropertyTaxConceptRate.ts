import type { Timestamps } from '@/shared/types/Timestamps';
import type { PropertyTaxConceptRateFilter } from '@/private/types/treasury/settings/PropertyTaxConceptRateFilter';

export type PropertyTaxConceptRate = {
    id?: number;
    value: number;
    divisor: number | null;
    divisor_label: string | null;
    applies_from_year: number;
    applies_to_year: number | null;
    applies_from_month: number;
    applies_to_month: number | null;
    concept_id: number;
    filters?: PropertyTaxConceptRateFilter[];
    filter_ids?: number[];
} & Timestamps;
