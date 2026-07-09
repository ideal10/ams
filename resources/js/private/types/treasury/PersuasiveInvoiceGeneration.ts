import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';

export type PersuasiveInvoiceGenerationState = 'pending' | 'processing' | 'completed' | 'failed';

export type PersuasiveInvoiceGeneration = {
    id?: string;
    name?: string | null;
    from_consecutive?: number;
    state?: PersuasiveInvoiceGenerationState;
    minimum_debt?: number | null;
    maximum_debt?: number | null;
    from_year?: number | null;
    to_year?: number | null;
    property_type_ids?: Array<string> | null;
    path?: string | null;
    bundle_folder?: string | null;
    total_count?: number;
    processed_count?: number;
    log_entries?: Array<{
        type: 'success' | 'error' | 'skipped';
        cadastral_code: string;
        message: string;
        timestamp: string;
    }> | null;
} & Timestamps & SoftDeletes;
