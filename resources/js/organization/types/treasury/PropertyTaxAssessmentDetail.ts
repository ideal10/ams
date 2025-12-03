import type { Timestamps } from '@/shared/Types/Timestamps';
import type { SoftDeletes } from '@/shared/Types/SoftDeletes';
import type { PropertyTaxRateSetting } from './property-tax-settings/PropertyTaxRateSetting';
import type { PropertyTaxAssessment } from './PropertyTaxAssessment';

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
