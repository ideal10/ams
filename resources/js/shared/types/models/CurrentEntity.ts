/**
 * The entity's business settings, as the current portal shares them. Counter
 * only receives the public identity and contact fields; the rest are Office only.
 */
export type EntitySettings = {
    department: string | null;
    entity: string | null;
    identification_number: string | null;
    identification_type: string | null;
    slogan: string | null;
    address: string | null;
    email: string | null;
    website: string | null;
    phone_number: string | null;
    bank_account?: string | null;
    payroll_operator?: string | null;
    persuasive_invoice_template?: string | null;
};

/**
 * The tenant's entity as the `entity` shared Inertia prop carries it (not the
 * Admin's entity record, see `Entity`).
 */
export type CurrentEntity = {
    id: string;
    /** Display name; the legal name printed on documents is `settings.entity`. */
    name: string;
    slug: string;
    branding: Record<string, unknown> | null;
    portals: string[];
    modules: string[];
    settings: EntitySettings;
};
