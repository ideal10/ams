import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';

export type PropertyTaxInvoice = {
    id?: string;
    property_id?: string;
    consecutive?: number;
    amount?: number;
    administrative_charge?: number | null;
    years?: Array<number>;
    due_date?: string;
    barcode_string?: string | null;
    paid_at?: string | null;
    assessments?: Array<PropertyTaxAssessment>;
    /** Set where regular and authorized invoices are listed together. */
    kind?: 'invoice' | 'authorized_invoice';
} & Timestamps & SoftDeletes;
