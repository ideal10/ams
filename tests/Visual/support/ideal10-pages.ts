/**
 * Pages of the standalone ideal-10.com app (checkout at the pinned commit,
 * seeded by tests/Visual/ideal10/seed.php). These baselines are what the Site
 * and Admin ported into AMS must reproduce.
 */
export interface Ideal10Page {
    area: "site" | "auth" | "admin";
    name: string;
    path: string;
    guest?: boolean;
    /** Signed in as the editor who still has a temporary password (instead of the admin). */
    temporaryPassword?: boolean;
    /** Expected HTTP status, for pages that are meant to fail (404). */
    status?: number;
}

export const ideal10Pages: Ideal10Page[] = [
    // Public site
    { area: "site", name: "home", path: "/", guest: true },
    { area: "site", name: "nosotros", path: "/nosotros", guest: true },
    { area: "site", name: "contacto", path: "/contacto", guest: true },
    { area: "site", name: "ideal-10", path: "/ideal-10", guest: true },
    {
        area: "site",
        name: "enlaces-de-interes",
        path: "/enlaces_de_interes",
        guest: true,
    },
    {
        area: "site",
        name: "componente-narrow",
        path: "/componentes/impuesto-predial",
        guest: true,
    },
    {
        area: "site",
        name: "componente-wide",
        path: "/componentes/tesoreria",
        guest: true,
    },
    {
        area: "site",
        name: "politica-datos",
        path: "/politica-de-tratamiento-de-datos",
        guest: true,
    },
    {
        area: "site",
        name: "not-found",
        path: "/no-existe",
        guest: true,
        status: 404,
    },

    // Sign-in
    { area: "auth", name: "login", path: "/login", guest: true },
    {
        area: "auth",
        name: "forgot-password",
        path: "/forgot-password",
        guest: true,
    },

    // Admin
    { area: "admin", name: "dashboard", path: "/admin" },
    { area: "admin", name: "profile", path: "/profile" },
    { area: "admin", name: "services-index", path: "/admin/services" },
    { area: "admin", name: "services-create", path: "/admin/services/create" },
    { area: "admin", name: "services-edit", path: "/admin/services/1/edit" },
    { area: "admin", name: "clients-index", path: "/admin/clients" },
    { area: "admin", name: "clients-create", path: "/admin/clients/create" },
    { area: "admin", name: "clients-edit", path: "/admin/clients/1/edit" },
    { area: "admin", name: "entities-create", path: "/admin/entities/create" },
    {
        area: "admin",
        name: "entities-edit",
        path: "/admin/entities/alcaldia-de-ejemplo/edit",
    },
    { area: "admin", name: "componentes-index", path: "/admin/componentes" },
    {
        area: "admin",
        name: "componentes-create",
        path: "/admin/componentes/create",
    },
    {
        area: "admin",
        name: "componentes-edit",
        path: "/admin/componentes/impuesto-predial/edit",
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
    { area: "admin", name: "users-index", path: "/admin/users" },
    { area: "admin", name: "users-create", path: "/admin/users/create" },
    { area: "admin", name: "users-edit", path: "/admin/users/1/edit" },
    { area: "admin", name: "audit-logs", path: "/admin/auditoria" },
    {
        area: "admin",
        name: "entity-directory",
        path: "/admin/directorio-entidades",
    },
    { area: "admin", name: "roles-index", path: "/admin/roles" },
    { area: "admin", name: "roles-create", path: "/admin/roles/create" },
    { area: "admin", name: "roles-edit", path: "/admin/roles/2/edit" },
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
