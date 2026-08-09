import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyTaxRateSetting } from '@/private/types/treasury/settings/PropertyTaxRateSetting';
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
    rate: PropertyTaxRateSetting;
    assessment: PropertyTaxAssessment;
    rate_id: number;
    assessment_id: number;
} & Timestamps & SoftDeletes;
