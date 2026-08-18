import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';
import type { Property } from '@/private/types/treasury/Property';

export type PropertyTaxAuthorizedInvoice = {
    id?: string;
    property_id?: string | null;
    account_statement_id?: string;
    consecutive?: number;
    amount: number;
    administrative_charge?: number | null;
    years: Array<number>;
    due_date?: string;
    barcode_string?: string | null;
    ip?: string | null;
    paid_at?: string | null;
    assessments?: Array<PropertyTaxAssessment>;
    property?: Property;
} & Timestamps & SoftDeletes;
