import type { PaymentProcessors } from "./PaymentProcessors";
import type { LegacyDatabaseCredentials } from "./LegacyDatabaseCredentials";

/**
 * Represents a domain associated with a tenant.
 *
 * A domain is a unique identifier for a tenant's web presence.
 *
 * @property {number} id - The unique identifier for the domain.
 * @property {string} domain - The domain name.
 * @property {string} tenant_id - The unique identifier of the tenant to which this domain belongs.
 * @property {string | null} created_at - The timestamp when the domain was created, or null if not set.
 * @property {string | null} updated_at - The timestamp when the domain was last updated, or null if not set.
 */
export type Domain = {
    id?: number;
    domain: string;
    tenant_id?: string | null;
    tenant?: Tenant | null;
    created_at?: string | null;
    updated_at?: string | null;
}

/**
 * Represents a tenant in the system.
 *
 * A tenant is an entity that can have multiple domains and payment processors.
 * Each tenant has a unique identifier, name, and various other attributes.
 *
 * @property {string} id - The unique identifier for the tenant.
 * @property {string} name - The name of the tenant.
 * @property {string} entity - The legal entity of the tenant.
 * @property {string} department - The department associated with the tenant.
 * @property {string} identification_number - The identification number of the tenant, such as a tax ID.
 * @property {string} slogan - The slogan or tagline of the tenant.
 * @property {string} address - The physical address of the tenant.
 * @property {string} email - The contact email for the tenant.
 * @property {string} website - The website URL of the tenant.
 * @property {string} phone - The contact phone number for the tenant.
 * @property {PaymentProcessors} payment_processors - The payment processors configured for the tenant.
 * @property {PaymentProcessors} test_payment_processors - The test payment processors configured for the tenant.
 * @property {Domain[]} domains - An array of domains associated with the tenant.
 * @property {string | null} created_at - The timestamp when the tenant was created, or null if not set.
 * @property {string | null} updated_at - The timestamp when the tenant was last updated, or null if not set.
 */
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
