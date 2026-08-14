import type { Timestamps } from '@/shared/types/Timestamps';
import type { ICATaxSanction } from '@/private/types/treasury/settings/ICATaxSanction';

export type DeclarationSanction = {
    id?: string;
    value: number;
    sanction?: ICATaxSanction | null;
    sanction_id?: number | null;
    declaration_id?: string;
} & Timestamps;
