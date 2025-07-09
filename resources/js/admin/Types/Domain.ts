import type { Tenant } from './Tenant';

export type Domain = {
    id?: number;
    domain: string;
    tenant_id?: string | null;
    tenant?: Tenant | null;
    created_at?: string | null;
    updated_at?: string | null;
}
