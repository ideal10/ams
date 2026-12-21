import type { Domain } from "@/shared/types/models/Domain";
import type { Timestamps } from "@/shared/types/Timestamps";

export type Tenant = {
    id?: string;
    name: string;
    entity: string;
    department: string;
    identification_number: string;
    slogan: string;
    image_file?: File | null
    signature_file?: File | null;
    address: string;
    email: string;
    website: string;
    phone_number: string;
    bank_account: string | null;
    domains: Domain[];
} & Timestamps;
