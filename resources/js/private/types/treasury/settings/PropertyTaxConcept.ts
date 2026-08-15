import type { Timestamps } from '@/shared/types/Timestamps';
import type { ActiveState } from '@/shared/types/ActiveState';
import type { PropertyTaxStatute } from '@/private/types/treasury/settings/PropertyTaxStatute';
import type { PropertyTaxConceptCap } from '@/private/types/treasury/settings/PropertyTaxConceptCap';
import type { PropertyTaxConceptRate } from '@/private/types/treasury/settings/PropertyTaxConceptRate';

export type PropertyTaxConcept = {
    id?: number;
    type: string;
    type_label: string;
    min_value: string | null;
    has_incentive_discount: boolean;
    has_interest: boolean;
    has_interest_discount: boolean;
    statute_id: number;
    cap_ids: number[];
    parent_concept_id: number | null;
    parent_concept_type: string | null;
    statute?: PropertyTaxStatute;
    rates?: PropertyTaxConceptRate[];
    caps?: PropertyTaxConceptCap[];
    parent?: PropertyTaxConcept | null;
} & Timestamps & ActiveState;
