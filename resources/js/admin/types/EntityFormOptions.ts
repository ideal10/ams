export type EntityFormOptions = {
    parents: { id: string; name: string }[];
    levels: { id: number; name: string }[];
    tenants: { id: string; name: string }[];
    availableModules: { value: string; label: string }[];
};

/** A Site client whose logo an entity or a product link may reuse. */
export type LogoClient = { id: number; name: string; img: string | null };

/** How the entity forms choose between none, an existing and a new tenant. */
export type TenantMode = 'none' | 'existing' | 'new';
