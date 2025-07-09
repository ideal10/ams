import type { PaymentProcessors } from "./PaymentProcessors";
import type { LegacyDatabaseCredentials } from "./LegacyDatabaseCredentials";
import type { Domain } from "./Domain";

export type Tenant = {
    id?: string;
    name: string;
    entity: string;
    department: string;
    identification_number: string;
    slogan: string;
    image_url?: string | null;
    image_file?: File | null
    address: string;
    email: string;
    website: string;
    phone_number: string;
    bank_account: string | null;
    payment_processors: PaymentProcessors;
    test_payment_processors: PaymentProcessors;
    legacy_database_credentials: LegacyDatabaseCredentials;
    domains: Domain[];
    created_at?: string | null;
    updated_at?: string | null;
}
