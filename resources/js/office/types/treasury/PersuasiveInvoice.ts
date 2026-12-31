import type { Timestamps } from '@/shared/types/Timestamps';
import type { Annullable } from '@/office/types/treasury/Annullable';
import type { PropertyTaxAssessment } from '@/office/types/treasury/PropertyTaxAssessment';
import type { Property } from '@/office/types/treasury/Property';

export type PersuasiveInvoice = {
    id: string;
    property_id?: string | null;
    persuasive_invoice_generation_id?: string | null;
    consecutive?: number;
    amount: number;
    administrative_charge?: number | null;
    prior_years_amount?: number | null;
    prior_years_from?: number | null;
    prior_years_to?: number | null;
    prior_years_predial?: number | null;
    prior_years_interest?: number | null;
    prior_years_sobretasa?: number | null;
    prior_years_descuento?: number | null;
    years: Array<number>;
    due_date?: string;
    barcode_string?: string | null;
    ip?: string | null;
    paid_at?: string | null;
    assessments?: Array<PropertyTaxAssessment>;
    property?: Property;
} & Timestamps & Annullable;
