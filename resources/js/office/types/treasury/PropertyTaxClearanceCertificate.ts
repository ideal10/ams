import type { Timestamps } from '@/shared/types/Timestamps';
import type { Annullable } from '@/office/types/treasury/Annullable';

export type PropertyTaxClearanceCertificate = {
    id: string;
    property_id?: string | null;
    consecutive?: number;
    valid_until?: string | null;
    purpose?: string | null;
    cash_receipt_number?: string | null;
} & Timestamps & Annullable;
