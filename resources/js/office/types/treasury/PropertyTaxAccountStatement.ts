import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyTaxAssessment } from '@/office/types/treasury/PropertyTaxAssessment';

export type PropertyTaxAccountStatement = {
    id: string;
    property_id?: string;
    consecutive?: number;
    years: Array<number>;
    valid_before?: string;
    total?: number;
    administrative_charge?: number | null;
    ip?: string | null;
    /** Its whole pesos per fiscal year, where the page asks for them. */
    year_amounts?: Array<{ fiscal_year: number; total: string; administrative_charge: string }>;
    assessments?: Array<PropertyTaxAssessment>;
} & Timestamps & SoftDeletes;
