import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';

export type PropertyTaxClearanceCertificate = {
    id?: string;
    property_id?: string | null;
    consecutive?: number;
    valid_until?: string | null;
    purpose?: string | null;
    cash_receipt_number?: string | null;
} & Timestamps & SoftDeletes;
