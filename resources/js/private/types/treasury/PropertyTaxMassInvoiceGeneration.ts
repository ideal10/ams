import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';

export type MassGenerationState = 'pending' | 'processing' | 'completed' | 'failed';

export type PropertyTaxMassInvoiceGeneration = {
    id?: string;
    name?: string | null;
    state?: MassGenerationState;
    minimum_debt?: number | null;
    maximum_debt?: number | null;
    from_year?: number | null;
    to_year?: number | null;
    property_type_ids?: Array<string> | null;
    path?: string | null;
    total_count?: number;
    processed_count?: number;
    log_entries?: Array<{
        type: 'success' | 'error';
        cadastral_code: string;
        message: string;
        timestamp: string;
    }> | null;
    bundle_state?: MassGenerationState | null;
    pdf_bundle_path?: string | null;
    zip_bundle_path?: string | null;
} & Timestamps & SoftDeletes;
