import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/private/types/treasury/PropertyOwner';

export type Property = {
    id?: string;
    registration_number: string | null;
    cadastral_code: string;
    records?: Array<PropertyRecord>;
    latest_record?: PropertyRecord;
    owners?: Array<PropertyOwner>;
    latest_main_owner?: PropertyOwner;
} & Timestamps & SoftDeletes;
