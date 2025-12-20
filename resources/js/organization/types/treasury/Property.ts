import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyRecord } from '@/organization/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/organization/types/treasury/PropertyOwner';

export type Property = {
    id?: number;
    registration_number: string | null;
    cadastral_code: string;
    records?: Array<PropertyRecord>;
    latest_record?: PropertyRecord;
    owners?: Array<PropertyOwner>;
    latest_main_owner?: PropertyOwner;
} & Timestamps & SoftDeletes;
