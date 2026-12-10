import type { Domain } from "@/shared/types/models/Domain";
import type { Timestamps } from "@/shared/types/Timestamps";

/**
 * The central tenant record. The entity's own business data (legal name,
 * identification, contact, bank account) lives in its tenant `entity_settings`
 * and reaches pages through the shared `entity.settings` prop. The PDF
 * letterhead logo and signature are uploaded by entity staff in Office.
 */
export type Tenant = {
    id?: string;
    name: string;
    domains: Domain[];
} & Timestamps;
