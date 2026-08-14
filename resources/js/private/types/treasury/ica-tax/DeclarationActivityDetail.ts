import type { Timestamps } from '@/shared/types/Timestamps';
import type { ICATaxEconomicActivity } from '@/private/types/treasury/settings/ICATaxEconomicActivity';

export type DeclarationActivityDetail = {
    id?: string;
    income: number;
    rate: number;
    value: number;
    economic_activity?: ICATaxEconomicActivity | null;
    economic_activity_id?: number | null;
    declaration_id?: string;
} & Timestamps;
