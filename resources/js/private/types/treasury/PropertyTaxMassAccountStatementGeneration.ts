import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { MassGenerationState } from '@/private/types/treasury/PropertyTaxMassInvoiceGeneration';

export type PropertyTaxMassAccountStatementGeneration = {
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
} & Timestamps & SoftDeletes;
