import type { Timestamps } from '@/shared/types/Timestamps';
import type { PropertyTaxConceptRateFilter } from '@/private/types/treasury/settings/PropertyTaxConceptRateFilter';
import type { PropertyTaxConcept } from '@/private/types/treasury/settings/PropertyTaxConcept';

export type PropertyTaxConceptRate = {
    id?: number;
    value: number;
    divisor: number | null;
    divisor_label: string | null;
    applies_from_year: number | null;
    applies_to_year: number | null;
    applies_from_month: number | null;
    applies_to_month: number | null;
    concept_id: number;
    concept?: PropertyTaxConcept;
    filters?: PropertyTaxConceptRateFilter[];
    filter_ids?: number[];
} & Timestamps;
