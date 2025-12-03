import type { Tenant } from "./Tenant";

export type Domain = {
    id?: number;
    domain: string;
    created_at?: string | null;
    updated_at?: string | null;
};
