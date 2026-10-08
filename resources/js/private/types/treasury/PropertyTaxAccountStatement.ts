import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';

export type PropertyTaxAccountStatement = {
    id?: string;
    property_id?: string;
    consecutive?: number;
    years: Array<number>;
    valid_before?: string;
    total?: number;
    administrative_charge?: number | null;
    ip?: string | null;
    assessments?: Array<PropertyTaxAssessment>;
} & Timestamps & SoftDeletes;
