import type { PropertyRecord } from '@/organization/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/organization/types/treasury/PropertyOwner';

export type PublicProperty = {
    id?: string;
    registration_number: string | null;
    cadastral_code: string;
    latest_record?: PropertyRecord;
    latest_main_owner?: PropertyOwner;
};
