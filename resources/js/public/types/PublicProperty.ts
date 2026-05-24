import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/private/types/treasury/PropertyOwner';

export type PublicProperty = {
    id?: string;
    registration_number: string | null;
    cadastral_code: string;
    latest_record?: PropertyRecord;
    latest_main_owner?: PropertyOwner;
};
