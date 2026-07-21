import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PrivateUser } from '@/private/types/models/PrivateUser';
import type { PayrollSheetEntry } from '@/private/types/human-resources/PayrollSheetEntry';

export type PayrollSheet = {
    id?: number;
    filename?: string;
    path?: string;
    fiscal_year?: number;
    month?: number;
    operator?: string;
    approved?: boolean;
    is_approved?: boolean;
    private_user_id?: string | null;
    user?: PrivateUser | null;
    entries?: Array<PayrollSheetEntry>;
} & Timestamps & SoftDeletes;
