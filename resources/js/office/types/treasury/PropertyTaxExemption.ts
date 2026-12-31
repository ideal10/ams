import type { Timestamps } from '@/shared/types/Timestamps';
import type { Annullable } from '@/office/types/treasury/Annullable';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyTaxAssessment } from '@/office/types/treasury/PropertyTaxAssessment';

export type PropertyTaxExemptionKind = 'exoneration' | 'exemption';

export type PropertyTaxExemption = {
    id: string;
    kind: PropertyTaxExemptionKind;
    property_id?: string | null;
    property?: Property | null;
    years?: Array<number>;
    amount?: number;
    resolution_number?: string | null;
    consecutive?: number;
    document_path?: string | null;
    document_filename?: string | null;
    created_by?: string | null;
    creator?: { id: string; name: string } | null;
    assessments?: Array<PropertyTaxAssessment>;
    financiero_voucher_number?: number | null;
    financiero_synced_at?: string | null;
    financiero_sync_error?: string | null;
} & Timestamps & Annullable;

export const exemptionKindLabels: Record<PropertyTaxExemptionKind, string> = {
    exoneration: 'Exoneración',
    exemption: 'Exento',
};
