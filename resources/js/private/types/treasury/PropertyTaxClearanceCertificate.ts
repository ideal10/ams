import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';

export type PropertyTaxClearanceCertificate = {
    id?: string;
    property_id?: string | null;
    consecutive?: number;
    valid_until?: string | null;
    purpose?: string | null;
    private_user_id?: string | null;
} & Timestamps & SoftDeletes;
