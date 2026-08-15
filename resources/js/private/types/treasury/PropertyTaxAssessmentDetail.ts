import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyTaxConceptRate } from '@/private/types/treasury/settings/PropertyTaxConceptRate';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';

export type PropertyTaxAssessmentDetail = {
    id?: number;
    type: string;
    gross_value: number | null;
    value: number;
    net_value: number | null;
    interest: number | null;
    incentive_discount: number | null;
    interest_discount: number | null;
    total: number;
    applied_caps: { type: string; label: string; values: number[] }[] | null;
    pre_floor_net_value: string | null;
    min_value_applied: boolean;
    concept_rate: PropertyTaxConceptRate | null;
    assessment: PropertyTaxAssessment;
    concept_rate_id: number;
    assessment_id: number;
} & Timestamps & SoftDeletes;
