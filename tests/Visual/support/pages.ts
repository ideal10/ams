import { readFileSync } from "node:fs";

/**
 * Every page the visual suite captures. `path` is relative to the surface's
 * host; ids refer to rows created by VisualSeeder on a fresh database.
 */
export type Surface = "admin" | "private" | "public";

export interface PageEntry {
    surface: Surface;
    /** Snapshot name, unique per surface. */
    name: string;
    path: string;
    /** Render without the saved session (login screens). */
    guest?: boolean;
}

type Fixtures = Record<string, string | number>;

/** Ids written by VisualSeeder; placeholders like `{property}` in a path resolve from it. */
export function resolvePath(path: string): string {
    const fixtures: Fixtures = JSON.parse(
        readFileSync(new URL("../.fixtures.json", import.meta.url), "utf8"),
    );

    return path.replace(/\{(\w+)\}/g, (_, key: string) => {
        if (!(key in fixtures)) {
            throw new Error(`Unknown fixture "${key}" in ${path}`);
        }

        return String(fixtures[key]);
    });
}

export const pages: PageEntry[] = [
    // Admin (central host)
    { surface: "admin", name: "login", path: "/admin/login", guest: true },
    { surface: "admin", name: "dashboard", path: "/admin" },
    { surface: "admin", name: "tenants-index", path: "/admin/tenants" },
    { surface: "admin", name: "tenants-create", path: "/admin/tenants/create" },
    {
        surface: "admin",
        name: "tenants-edit",
        path: "/admin/tenants/visual/edit",
    },
    {
        surface: "admin",
        name: "electronic-payment-settings-index",
        path: "/admin/electronic-payment-settings",
    },
    {
        surface: "admin",
        name: "electronic-payment-settings-create",
        path: "/admin/electronic-payment-settings/create",
    },
    {
        surface: "admin",
        name: "financiero-bridge",
        path: "/admin/financiero-bridge",
    },

    // Public (tenant host)
    { surface: "public", name: "login", path: "/login", guest: true },
    { surface: "public", name: "register", path: "/register", guest: true },
    { surface: "public", name: "home", path: "/" },
    { surface: "public", name: "help", path: "/ayuda" },
    { surface: "public", name: "property-tax-index", path: "/predial" },
    {
        surface: "public",
        name: "property-tax-show",
        path: "/predial/{property}",
    },
    { surface: "public", name: "legal-notifications", path: "/notificaciones" },

    // Private (tenant host)
    { surface: "private", name: "login", path: "/private/login", guest: true },
    { surface: "private", name: "root", path: "/private" },
    {
        surface: "private",
        name: "administration",
        path: "/private/administration",
    },
    {
        surface: "private",
        name: "audit-activity-log",
        path: "/private/audit/activity_log",
    },
    {
        surface: "private",
        name: "roles-index",
        path: "/private/authorization/roles",
    },
    {
        surface: "private",
        name: "roles-create",
        path: "/private/authorization/roles/create",
    },
    {
        surface: "private",
        name: "users-index",
        path: "/private/authorization/users",
    },
    {
        surface: "private",
        name: "human-resources",
        path: "/private/human_resources",
    },
    {
        surface: "private",
        name: "payroll-sheets-index",
        path: "/private/human_resources/payroll_sheets",
    },
    {
        surface: "private",
        name: "payroll-sheet-formats",
        path: "/private/human_resources/payroll_sheet_formats",
    },
    { surface: "private", name: "treasury", path: "/private/treasury" },
    {
        surface: "private",
        name: "treasury-properties-index",
        path: "/private/treasury/properties",
    },
    {
        surface: "private",
        name: "treasury-property-show",
        path: "/private/treasury/properties/{property}",
    },
    {
        surface: "private",
        name: "treasury-property-assessments-index",
        path: "/private/treasury/properties/{property}/assessments",
    },
    {
        surface: "private",
        name: "treasury-property-assessments-create",
        path: "/private/treasury/properties/{property}/assessments/create",
    },
    {
        surface: "private",
        name: "treasury-property-invoices-index",
        path: "/private/treasury/properties/{property}/invoices",
    },
    {
        surface: "private",
        name: "treasury-property-invoices-create",
        path: "/private/treasury/properties/{property}/invoices/create",
    },
    {
        surface: "private",
        name: "treasury-property-account-statements-index",
        path: "/private/treasury/properties/{property}/account_statements",
    },
    {
        surface: "private",
        name: "treasury-property-agreements-index",
        path: "/private/treasury/properties/{property}/agreements",
    },
    {
        surface: "private",
        name: "treasury-property-exemptions-index",
        path: "/private/treasury/properties/{property}/exemptions",
    },
    {
        surface: "private",
        name: "treasury-property-forgiveness-index",
        path: "/private/treasury/properties/{property}/forgiveness",
    },
    {
        surface: "private",
        name: "treasury-property-clearance-certificates-index",
        path: "/private/treasury/properties/{property}/clearance_certificates",
    },
    {
        surface: "private",
        name: "treasury-property-persuasive-invoices-index",
        path: "/private/treasury/properties/{property}/persuasive_invoices",
    },
    {
        surface: "private",
        name: "treasury-property-authorized-invoices-index",
        path: "/private/treasury/properties/{property}/authorized_invoices",
    },
    {
        surface: "private",
        name: "treasury-invoices",
        path: "/private/treasury/invoices",
    },
    {
        surface: "private",
        name: "treasury-account-statements",
        path: "/private/treasury/account_statements",
    },
    {
        surface: "private",
        name: "treasury-agreements",
        path: "/private/treasury/agreements",
    },
    {
        surface: "private",
        name: "treasury-agreement-installment-payments",
        path: "/private/treasury/agreement_installment_payments",
    },
    {
        surface: "private",
        name: "treasury-authorized-invoices",
        path: "/private/treasury/authorized_invoices",
    },
    {
        surface: "private",
        name: "treasury-clearance-certificates",
        path: "/private/treasury/clearance_certificates",
    },
    {
        surface: "private",
        name: "treasury-exemptions",
        path: "/private/treasury/exemptions",
    },
    {
        surface: "private",
        name: "treasury-forgiveness",
        path: "/private/treasury/forgiveness",
    },
    {
        surface: "private",
        name: "treasury-fiscal-units",
        path: "/private/treasury/fiscal_units",
    },
    {
        surface: "private",
        name: "treasury-interest-rates",
        path: "/private/treasury/interest_rates",
    },
    {
        surface: "private",
        name: "treasury-notifications",
        path: "/private/treasury/notifications",
    },
    {
        surface: "private",
        name: "treasury-persuasive-invoices",
        path: "/private/treasury/persuasive_invoices",
    },
    {
        surface: "private",
        name: "treasury-persuasive-invoice-generations",
        path: "/private/treasury/persuasive_invoice_generations",
    },
    {
        surface: "private",
        name: "treasury-persuasive-invoice-generations-create",
        path: "/private/treasury/persuasive_invoice_generations/create",
    },
    {
        surface: "private",
        name: "treasury-mass-account-statements",
        path: "/private/treasury/mass_account_statement_generations",
    },
    {
        surface: "private",
        name: "treasury-mass-account-statements-create",
        path: "/private/treasury/mass_account_statement_generations/create",
    },
    {
        surface: "private",
        name: "treasury-predial-igac-updates",
        path: "/private/treasury/predial_igac_updates",
    },
    {
        surface: "private",
        name: "treasury-update-igac",
        path: "/private/treasury/update_igac",
    },
    {
        surface: "private",
        name: "treasury-property-data-imports",
        path: "/private/treasury/property_data_imports",
    },
    {
        surface: "private",
        name: "treasury-property-data-imports-create",
        path: "/private/treasury/property_data_imports/create",
    },
    {
        surface: "private",
        name: "treasury-property-mutations",
        path: "/private/treasury/property_mutations",
    },
    {
        surface: "private",
        name: "treasury-property-mutations-create",
        path: "/private/treasury/property_mutations/create",
    },
    {
        surface: "private",
        name: "treasury-property-tax",
        path: "/private/treasury/property_tax",
    },
    {
        surface: "private",
        name: "settings-concepts",
        path: "/private/treasury/property_tax/settings/concepts",
    },
    {
        surface: "private",
        name: "settings-concepts-create",
        path: "/private/treasury/property_tax/settings/concepts/create",
    },
    {
        surface: "private",
        name: "settings-concept-caps",
        path: "/private/treasury/property_tax/settings/concept_caps",
    },
    {
        surface: "private",
        name: "settings-concept-rate-filters",
        path: "/private/treasury/property_tax/settings/concept_rate_filters",
    },
    {
        surface: "private",
        name: "settings-document-settings",
        path: "/private/treasury/property_tax/settings/document_settings",
    },
    {
        surface: "private",
        name: "settings-economic-destinations",
        path: "/private/treasury/property_tax/settings/economic_destinations",
    },
    {
        surface: "private",
        name: "settings-incentive-discounts",
        path: "/private/treasury/property_tax/settings/incentive_discounts",
    },
    {
        surface: "private",
        name: "settings-interest-discounts",
        path: "/private/treasury/property_tax/settings/interest_discounts",
    },
    {
        surface: "private",
        name: "settings-persuasive-invoice-template",
        path: "/private/treasury/property_tax/settings/persuasive_invoice_template",
    },
    {
        surface: "private",
        name: "settings-property-types",
        path: "/private/treasury/property_tax/settings/property_types",
    },
    {
        surface: "private",
        name: "settings-statutes",
        path: "/private/treasury/property_tax/settings/statutes",
    },
    {
        surface: "private",
        name: "roles-edit",
        path: "/private/authorization/roles/{role}/edit",
    },
    {
        surface: "private",
        name: "settings-statutes-create",
        path: "/private/treasury/property_tax/settings/statutes/create",
    },
    {
        surface: "private",
        name: "settings-statutes-edit",
        path: "/private/treasury/property_tax/settings/statutes/{statute}/edit",
    },
    {
        surface: "private",
        name: "settings-statutes-debug",
        path: "/private/treasury/property_tax/settings/statutes/{statute}/debug",
    },
    {
        surface: "private",
        name: "settings-concepts-edit",
        path: "/private/treasury/property_tax/settings/concepts/{concept}/edit",
    },
    {
        surface: "private",
        name: "settings-concepts-rates-create",
        path: "/private/treasury/property_tax/settings/concepts/{concept}/rates/create",
    },
    {
        surface: "private",
        name: "settings-rates-edit",
        path: "/private/treasury/property_tax/settings/rates/{conceptRate}/edit",
    },
    {
        surface: "private",
        name: "settings-property-types-create",
        path: "/private/treasury/property_tax/settings/property_types/create",
    },
    {
        surface: "private",
        name: "settings-property-types-edit",
        path: "/private/treasury/property_tax/settings/property_types/{propertyType}/edit",
    },
    {
        surface: "private",
        name: "settings-economic-destinations-create",
        path: "/private/treasury/property_tax/settings/economic_destinations/create",
    },
    {
        surface: "private",
        name: "settings-economic-destinations-edit",
        path: "/private/treasury/property_tax/settings/economic_destinations/{economicDestination}/edit",
    },
    {
        surface: "private",
        name: "settings-statutes-show",
        path: "/private/treasury/property_tax/settings/statutes/{statute}",
    },
];
