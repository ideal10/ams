import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { OfficeUser } from '@/private/types/models/OfficeUser';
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
    office_user_id?: string | null;
    user?: OfficeUser | null;
    entries?: Array<PayrollSheetEntry>;
} & Timestamps & SoftDeletes;
