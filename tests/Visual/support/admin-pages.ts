/**
 * Admin pages ported from ideal-10.com, as AMS serves them (central host,
 * VisualSeeder + VisualSiteSeeder), each compared with the ideal-10.com
 * baseline of the same page (`ideal10/{area}/{name}.png`, see
 * ideal10-pages.ts). The names are the baseline names; the paths are AMS's
 * (English resource names, product modules instead of "componentes").
 */
export interface AdminParityPage {
    area: "auth" | "admin";
    /** The ideal-10.com baseline this page must match. */
    name: string;
    path: string;
    guest?: boolean;
    /** Signed in as the editor who still has a temporary password (instead of the admin). */
    temporaryPassword?: boolean;
}

export const adminParityPages: AdminParityPage[] = [
    // Sign-in
    { area: "auth", name: "login", path: "/admin/login", guest: true },
    {
        area: "auth",
        name: "forgot-password",
        path: "/admin/forgot-password",
        guest: true,
    },

    // Admin
    { area: "admin", name: "dashboard", path: "/admin" },
    { area: "admin", name: "services-index", path: "/admin/services" },
    { area: "admin", name: "services-create", path: "/admin/services/create" },
    { area: "admin", name: "services-edit", path: "/admin/services/1/edit" },
    { area: "admin", name: "clients-index", path: "/admin/clients" },
    { area: "admin", name: "clients-create", path: "/admin/clients/create" },
    { area: "admin", name: "clients-edit", path: "/admin/clients/1/edit" },
    {
        area: "admin",
        name: "componentes-index",
        path: "/admin/product-modules",
    },
    {
        area: "admin",
        name: "componentes-create",
        path: "/admin/product-modules/create",
    },
    {
        area: "admin",
        name: "componentes-edit",
        path: "/admin/product-modules/impuesto-predial/edit",
    },
    {
        area: "admin",
        name: "interest-links-index",
        path: "/admin/interest-links",
    },
    {
        area: "admin",
        name: "interest-links-create",
        path: "/admin/interest-links/create",
    },
    {
        area: "admin",
        name: "interest-links-edit",
        path: "/admin/interest-links/1/edit",
    },
    {
        area: "admin",
        name: "support-phones-index",
        path: "/admin/support-phones",
    },
    {
        area: "admin",
        name: "support-phones-create",
        path: "/admin/support-phones/create",
    },
    {
        area: "admin",
        name: "support-phones-edit",
        path: "/admin/support-phones/1/edit",
    },
    { area: "admin", name: "help-modules-index", path: "/admin/help-modules" },
    {
        area: "admin",
        name: "help-modules-create",
        path: "/admin/help-modules/create",
    },
    { area: "admin", name: "help-modules-show", path: "/admin/help-modules/1" },
    {
        area: "admin",
        name: "help-articles-edit",
        path: "/admin/help-articles/primeros-pasos-de-contabilidad/edit",
    },
    { area: "admin", name: "publications-index", path: "/admin/publications" },
    {
        area: "admin",
        name: "publications-create",
        path: "/admin/publications/create",
    },
    {
        area: "admin",
        name: "publications-edit",
        path: "/admin/publications/1/edit",
    },
    {
        area: "admin",
        name: "entity-directory",
        path: "/admin/directorio-entidades",
    },
    { area: "admin", name: "entities-create", path: "/admin/entities/create" },
    {
        area: "admin",
        name: "entities-edit",
        path: "/admin/entities/01HSEEDENT0000000000000001/edit",
    },
    { area: "admin", name: "users-index", path: "/admin/users" },
    { area: "admin", name: "users-create", path: "/admin/users/create" },
    { area: "admin", name: "users-edit", path: "/admin/users/1/edit" },
    { area: "admin", name: "roles-index", path: "/admin/roles" },
    { area: "admin", name: "roles-create", path: "/admin/roles/create" },
    { area: "admin", name: "roles-edit", path: "/admin/roles/2/edit" },
    { area: "admin", name: "audit-logs", path: "/admin/auditoria" },
    {
        area: "admin",
        name: "contact-messages-index",
        path: "/admin/mensajes-contacto",
    },
    {
        area: "admin",
        name: "contact-messages-show",
        path: "/admin/mensajes-contacto/1",
    },
    {
        area: "admin",
        name: "privacy-policy-index",
        path: "/admin/politica-datos",
    },
    {
        area: "admin",
        name: "privacy-policy-edit",
        path: "/admin/politica-datos/borrador",
    },
    {
        area: "admin",
        name: "privacy-policy-show",
        path: "/admin/politica-datos/versiones/1",
    },
    {
        area: "admin",
        name: "temporary-password",
        path: "/admin",
        temporaryPassword: true,
    },
];

/**
 * Sections AMS has and ideal-10.com does not (entity levels, payment
 * settings, the Financiero bridge, monitoring, the AMS sections of the
 * entity form, marked `.ams-only`). They are hidden while
 * comparing, so the sidebar and the dashboard cards of the ported sections
 * can match; everything else is compared as rendered.
 */
export const amsOnlySectionsCss = `
a[href$="/admin/entity-levels"], a[href$="/pulse"], a[href$="/telescope"] { display: none !important; }
/* The entity directory is then the group's last item: no gap below it. */
nav a[href$="/admin/directorio-entidades"] { margin-block-end: 0 !important; }
/* AMS-only blocks of the entity pages (slug, tenant, portals, modules, integrations), and the AMS demo tenant's entity in the directory. */
.ams-only, li[data-tenant] { display: none !important; }
:is(nav, .space-y-8) > div:has(a[href$="/admin/electronic-payment-settings"]) { display: none !important; }
`;
