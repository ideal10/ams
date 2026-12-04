import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { BackgroundJobState } from '@/private/types/BackgroundJobState';

export type MassGenerationState = BackgroundJobState;

export type PersuasiveInvoiceGenerationState = MassGenerationState;

export type MassGenerationLogEntry = {
    type: 'success' | 'error' | 'skipped';
    cadastral_code: string;
    message: string;
    timestamp: string;
};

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
    folder?: string | null;
    total_count?: number;
    processed_count?: number;
    documents_state?: PersuasiveInvoiceGenerationState | null;
    documents_processed_count?: number;
    persuasive_invoices_count?: number;
    documents_exception?: string | null;
    log_entries?: Array<MassGenerationLogEntry> | null;
} & Timestamps & SoftDeletes;
