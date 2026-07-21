import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';

export type PropertyTaxForgiveness = {
    id?: string;
    property_id?: string | null;
    reason?: string;
    years?: Array<number>;
    amount?: number;
    resolution_number?: string | null;
    consecutive?: number;
    document_path?: string | null;
    document_filename?: string | null;
} & Timestamps & SoftDeletes;
