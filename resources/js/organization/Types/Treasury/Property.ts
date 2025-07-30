import type { Timestamps } from '@/shared/Types/Timestamps';
import type { SoftDeletes } from '@/shared/Types/SoftDeletes';
import type { PropertyRecord } from './PropertyRecord';
import type { PropertyOwner } from './PropertyOwner';

export type Property = {
    id?: number;
    registration_number: string | null;
    cadastral_code: string;
    records?: Array<PropertyRecord>;
    latest_record?: PropertyRecord;
    owners?: Array<PropertyOwner>;
    latest_main_owner?: PropertyOwner;
} & Timestamps & SoftDeletes;
