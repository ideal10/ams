import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyTaxRateSetting } from '@/organization/types/treasury/property-tax-settings/PropertyTaxRateSetting';
import type { PropertyTaxAssessment } from '@/organization/types/treasury/PropertyTaxAssessment';

export type PropertyTaxAssessmentDetail = {
    id?: number;
    value: number;
    interest: number | null;
    incentive_discount: number | null;
    interest_discount: number | null;
    total: number;
    rate: PropertyTaxRateSetting;
    assessment: PropertyTaxAssessment;
    rate_id: number;
    assessment_id: number;
} & Timestamps & SoftDeletes;
