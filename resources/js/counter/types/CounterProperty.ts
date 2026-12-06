import type { PropertyRecord } from '@/office/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/office/types/treasury/PropertyOwner';

export type CounterProperty = {
    id?: string;
    registration_number: string | null;
    cadastral_code: string;
    latest_record?: PropertyRecord;
    latest_main_owner?: PropertyOwner;
};
