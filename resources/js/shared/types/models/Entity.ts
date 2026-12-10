import type { Timestamps } from "@/shared/types/Timestamps";

export type EntityBranding = {
    logo?: string | null;
    primary_color?: string | null;
    secondary_color?: string | null;
};

export type Entity = {
    id?: string;
    tenant_id: string | null;
    parent_id: string | null;
    entity_level_id: number | null;
    name: string;
    slug: string;
    subdomain: string | null;
    code: string | null;
    is_active: boolean;
    is_listed: boolean;
    is_office_enabled: boolean;
    is_counter_enabled: boolean;
    branding: EntityBranding | null;
    tenant?: { id: string; name: string } | null;
    parent?: { id: string; name: string } | null;
    level?: { id: number; name: string } | null;
} & Timestamps;

export type EntityLevel = {
    id: number;
    name: string;
    sort_order: number;
    entities_count?: number;
};
