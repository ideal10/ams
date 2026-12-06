import { readFileSync } from "node:fs";

/**
 * Every page the visual suite captures. `path` is relative to the surface's
 * host; ids refer to rows created by VisualSeeder on a fresh database.
 */
/**
 * "private" and "public" are the Office and Counter portals; the names predate
 * their rename and are kept so the baseline images keep their paths.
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
    { surface: "private", name: "login", path: "/office/login", guest: true },
    { surface: "private", name: "root", path: "/office" },
    {
        surface: "private",
        name: "administration",
        path: "/office/administration",
    },
    {
        surface: "private",
        name: "audit-activity-log",
        path: "/office/audit/activity_log",
    },
    {
        surface: "private",
        name: "roles-index",
        path: "/office/authorization/roles",
    },
    {
        surface: "private",
        name: "roles-create",
        path: "/office/authorization/roles/create",
    },
    {
        surface: "private",
        name: "users-index",
        path: "/office/authorization/users",
    },
    {
        surface: "private",
        name: "human-resources",
        path: "/office/human_resources",
    },
    {
        surface: "private",
        name: "payroll-sheets-index",
        path: "/office/human_resources/payroll_sheets",
    },
    {
        surface: "private",
        name: "payroll-sheet-formats",
        path: "/office/human_resources/payroll_sheet_formats",
    },
    { surface: "private", name: "treasury", path: "/office/treasury" },
    {
        surface: "private",
        name: "treasury-properties-index",
        path: "/office/treasury/properties",
    },
    {
        surface: "private",
        name: "treasury-property-show",
        path: "/office/treasury/properties/{property}",
    },
    {
        surface: "private",
        name: "treasury-property-assessments-index",
        path: "/office/treasury/properties/{property}/assessments",
    },
    {
        surface: "private",
        name: "treasury-property-assessments-create",
        path: "/office/treasury/properties/{property}/assessments/create",
    },
    {
        surface: "private",
        name: "treasury-property-invoices-index",
        path: "/office/treasury/properties/{property}/invoices",
    },
    {
        surface: "private",
        name: "treasury-property-invoices-create",
        path: "/office/treasury/properties/{property}/invoices/create",
    },
    {
        surface: "private",
        name: "treasury-property-account-statements-index",
        path: "/office/treasury/properties/{property}/account_statements",
    },
    {
        surface: "private",
        name: "treasury-property-agreements-index",
        path: "/office/treasury/properties/{property}/agreements",
    },
    {
        surface: "private",
        name: "treasury-property-exemptions-index",
        path: "/office/treasury/properties/{property}/exemptions",
    },
    {
        surface: "private",
        name: "treasury-property-forgiveness-index",
        path: "/office/treasury/properties/{property}/forgiveness",
    },
    {
        surface: "private",
        name: "treasury-property-clearance-certificates-index",
        path: "/office/treasury/properties/{property}/clearance_certificates",
    },
    {
        surface: "private",
        name: "treasury-property-persuasive-invoices-index",
        path: "/office/treasury/properties/{property}/persuasive_invoices",
    },
    {
        surface: "private",
        name: "treasury-property-authorized-invoices-index",
        path: "/office/treasury/properties/{property}/authorized_invoices",
    },
    {
        surface: "private",
        name: "treasury-invoices",
        path: "/office/treasury/invoices",
    },
    {
        surface: "private",
        name: "treasury-account-statements",
        path: "/office/treasury/account_statements",
    },
    {
        surface: "private",
        name: "treasury-agreements",
        path: "/office/treasury/agreements",
    },
    {
        surface: "private",
        name: "treasury-agreement-installment-payments",
        path: "/office/treasury/agreement_installment_payments",
    },
    {
        surface: "private",
        name: "treasury-authorized-invoices",
        path: "/office/treasury/authorized_invoices",
    },
    {
        surface: "private",
        name: "treasury-clearance-certificates",
        path: "/office/treasury/clearance_certificates",
    },
    {
        surface: "private",
        name: "treasury-exemptions",
        path: "/office/treasury/exemptions",
    },
    {
        surface: "private",
        name: "treasury-forgiveness",
        path: "/office/treasury/forgiveness",
    },
    {
        surface: "private",
        name: "treasury-fiscal-units",
        path: "/office/treasury/fiscal_units",
    },
    {
        surface: "private",
        name: "treasury-interest-rates",
        path: "/office/treasury/interest_rates",
    },
    {
        surface: "private",
        name: "treasury-notifications",
        path: "/office/treasury/notifications",
    },
    {
        surface: "private",
        name: "treasury-persuasive-invoices",
        path: "/office/treasury/persuasive_invoices",
    },
    {
        surface: "private",
        name: "treasury-persuasive-invoice-generations",
        path: "/office/treasury/persuasive_invoice_generations",
    },
    {
        surface: "private",
        name: "treasury-persuasive-invoice-generations-create",
        path: "/office/treasury/persuasive_invoice_generations/create",
    },
    {
        surface: "private",
        name: "treasury-mass-account-statements",
        path: "/office/treasury/mass_account_statement_generations",
    },
    {
        surface: "private",
        name: "treasury-mass-account-statements-create",
        path: "/office/treasury/mass_account_statement_generations/create",
    },
    {
        surface: "private",
        name: "treasury-predial-igac-updates",
        path: "/office/treasury/predial_igac_updates",
    },
    {
        surface: "private",
        name: "treasury-update-igac",
        path: "/office/treasury/update_igac",
    },
    {
        surface: "private",
        name: "treasury-property-data-imports",
        path: "/office/treasury/property_data_imports",
    },
    {
        surface: "private",
        name: "treasury-property-data-imports-create",
        path: "/office/treasury/property_data_imports/create",
    },
    {
        surface: "private",
        name: "treasury-property-mutations",
        path: "/office/treasury/property_mutations",
    },
    {
        surface: "private",
        name: "treasury-property-mutations-create",
        path: "/office/treasury/property_mutations/create",
    },
    {
        surface: "private",
        name: "treasury-property-tax",
        path: "/office/treasury/property_tax",
    },
    {
        surface: "private",
        name: "settings-concepts",
        path: "/office/treasury/property_tax/settings/concepts",
    },
    {
        surface: "private",
        name: "settings-concepts-create",
        path: "/office/treasury/property_tax/settings/concepts/create",
    },
    {
        surface: "private",
        name: "settings-concept-caps",
        path: "/office/treasury/property_tax/settings/concept_caps",
    },
    {
        surface: "private",
        name: "settings-concept-rate-filters",
        path: "/office/treasury/property_tax/settings/concept_rate_filters",
    },
    {
        surface: "private",
        name: "settings-document-settings",
        path: "/office/treasury/property_tax/settings/document_settings",
    },
    {
        surface: "private",
        name: "settings-economic-destinations",
        path: "/office/treasury/property_tax/settings/economic_destinations",
    },
    {
        surface: "private",
        name: "settings-incentive-discounts",
        path: "/office/treasury/property_tax/settings/incentive_discounts",
    },
    {
        surface: "private",
        name: "settings-interest-discounts",
        path: "/office/treasury/property_tax/settings/interest_discounts",
    },
    {
        surface: "private",
        name: "settings-persuasive-invoice-template",
        path: "/office/treasury/property_tax/settings/persuasive_invoice_template",
    },
    {
        surface: "private",
        name: "settings-property-types",
        path: "/office/treasury/property_tax/settings/property_types",
    },
    {
        surface: "private",
        name: "settings-statutes",
        path: "/office/treasury/property_tax/settings/statutes",
    },
    {
        surface: "private",
        name: "roles-edit",
        path: "/office/authorization/roles/{role}/edit",
    },
    {
        surface: "private",
        name: "settings-statutes-create",
        path: "/office/treasury/property_tax/settings/statutes/create",
    },
    {
        surface: "private",
        name: "settings-statutes-edit",
        path: "/office/treasury/property_tax/settings/statutes/{statute}/edit",
    },
    {
        surface: "private",
        name: "settings-statutes-debug",
        path: "/office/treasury/property_tax/settings/statutes/{statute}/debug",
    },
    {
        surface: "private",
        name: "settings-concepts-edit",
        path: "/office/treasury/property_tax/settings/concepts/{concept}/edit",
    },
    {
        surface: "private",
        name: "settings-concepts-rates-create",
        path: "/office/treasury/property_tax/settings/concepts/{concept}/rates/create",
    },
    {
        surface: "private",
        name: "settings-rates-edit",
        path: "/office/treasury/property_tax/settings/rates/{conceptRate}/edit",
    },
    {
        surface: "private",
        name: "settings-property-types-create",
        path: "/office/treasury/property_tax/settings/property_types/create",
    },
    {
        surface: "private",
        name: "settings-property-types-edit",
        path: "/office/treasury/property_tax/settings/property_types/{propertyType}/edit",
    },
    {
        surface: "private",
        name: "settings-economic-destinations-create",
        path: "/office/treasury/property_tax/settings/economic_destinations/create",
    },
    {
        surface: "private",
        name: "settings-economic-destinations-edit",
        path: "/office/treasury/property_tax/settings/economic_destinations/{economicDestination}/edit",
    },
    {
        surface: "private",
        name: "settings-statutes-show",
        path: "/office/treasury/property_tax/settings/statutes/{statute}",
    },
];
