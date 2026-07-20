# Project Orientation

This project is AMS, the internal Accounting Management System. It started as
Financiero AMS and the 0.1 version is still visible on `main`. The active 0.2
branch is a major refactor that changes both structure and language.

The app is proprietary. Documentation, comments, issue notes, and internal
implementation language should assume a private team and a long-lived product.
Avoid public-project wording such as contribution guidelines for external
contributors, community support, or generic Laravel boilerplate explanations.

## Product Scope

AMS supports financial administration for municipal or organization tenants.
The current codebase is most mature around property tax.

Main user groups:

- platform maintainers, who manage tenants and central system access;
- tenant staff, who work inside a municipality or organization dashboard;
- public users or citizens, who search public property-tax information and use
  payment-related flows;
- background processes, imports, and integrations that keep tenant financial
  data aligned with external or legacy sources.

Primary product capabilities currently visible in the codebase:

- tenant provisioning and domain assignment;
- per-tenant database isolation;
- Admin login and tenant management;
- Private login and tenant staff dashboard entry points;
- Public home and property-tax search;
- property records, owners, and yearly records;
- property tax settings: statutes, rate settings, rate filters, rate caps,
  property types, economic destinations, incentives, interest discounts,
  interest rates, and fiscal units (formerly "currency units" — renamed
  stack-wide);
- property tax assessment calculation, including rate caps and discount
  interactions (see `treasury-property-tax.md`, `gaps.md` §1);
- invoice, account statement, mass-generation, and persuasive-invoice
  (collection notice) document flows, including GS1-128 barcodes;
- electronic payment processing (Ecollect fully wired; Wompi partially — see
  `gaps.md` §3);
- an `Agreement`/`AgreementInstallment`/`AgreementPayment` payment-plan domain
  (installment agreements against property tax debt), currently reachable
  only through the Financiero API bridge (`gaps.md` §7);
- a Financiero HTTP bridge (`gaps.md` §6) replacing direct cross-database
  access between AMS and financiero (this app's legacy predecessor, still
  running in parallel under `docker/dev/financiero/src` for domains not yet
  migrated) — property-tax reads/writes, payroll reads, embed-token login;
- PDF templates for financial documents;
- raw payroll sheet parsing/settings for the Human Resources module via the
  Financiero bridge — full payroll parsing/approval intentionally stays in
  financiero rather than being ported into AMS 0.2 (see `gaps.md` §0);
- migration support from the DFU work area when present under `ams-dfu/`.

Still stub-only (routed to a placeholder page, not real functionality):
clearance certificates (Paz y Salvo) and debt forgiveness (Prescripción) —
see `gaps.md` §2.

## Current Branch State

The 0.2 branch is WIP. Do not assume every file is finished because it exists.
Some directories represent the target architecture; others are holding areas
for legacy code until migration is complete.

Important signs of current state:

- `app/Admin`, `app/Private`, and `app/Public` are the intended backend
  boundaries.
- `resources/js/admin`, `resources/js/private`, `resources/js/public`, and
  `resources/js/shared` are the intended frontend boundaries.
- `resources/js/private/pages_` and `resources/js/public/pages_` contain
  unmigrated or partially migrated legacy pages. Treat the trailing underscore
  as a warning label.
- `routes/private/web/treasury.php` contains both active 0.2 routes and a large
  commented block of 0.1-era routes. Do not reactivate old routes as-is.
- Some classes contain TODOs for deliberate gaps, not accidental omissions.
  Respect those TODOs and document any behavior that depends on them.
- The `main` branch shows 0.1: one more mixed app, Spanish module names,
  `app/Http/Controllers/Tesoreria`, `app/Models/Tesoreria`, and
  `resources/js/Pages`. Use it for behavioral reference, not as the model for
  new placement.

## Repository Map

High-value paths:

- `app/Admin`: central platform/admin backend.
- `app/Private`: tenant staff backend and tenant business logic.
- `app/Public`: public/citizen-facing backend.
- `app/Http`: shared Laravel middleware and base controllers.
- `app/Models/Tenant.php`: central tenant model and legacy database connection
  helper.
- `app/Providers/TenancyServiceProvider.php`: tenant lifecycle and tenancy
  bootstrapping.
- `bootstrap/app.php`: route registration, middleware groups, and app-level
  wiring.
- `routes/admin`: central admin web routes.
- `routes/private`: tenant staff web and API routes.
- `routes/public`: tenant public web routes.
- `resources/js/admin`: Admin Vue entry, layouts, pages, composables, types.
- `resources/js/private`: Private Vue entry, layouts, pages, composables, types.
- `resources/js/public`: Public Vue entry, layouts, pages, composables, types.
- `resources/js/shared`: reusable frontend components, composables, plugins,
  and shared types.
- `resources/views/admin.blade.php`, `private.blade.php`, `public.blade.php`:
  separate Inertia root views.
- `database/migrations/2026_06_02_000000_create_central_schema_tables.php`:
  central database schema migration.
- `database/migrations/tenant/2026_06_02_000000_create_tenant_schema_tables.php`:
  tenant database schema migration.
- `database/seeders`: central and tenant seed data.
- `tests/Admin`, `tests/Private`, `tests/Public`: target test separation.
- `.ai/guidelines/ams-internal-docs.md`: AMS-specific Laravel Boost context
  that is injected into generated agent guidance.
- `AGENTS.md`, `CLAUDE.md`, `.codex/config.toml`: generated Laravel Boost
  agent and MCP integration files for Codex and Claude Code.

## Main Branch Context

Use `main` for historical context only. The old 0.1 version used:

- `app/Http/Controllers/Tesoreria/*`;
- `app/Models/Tesoreria/*`;
- `app/Helpers/Tesoreria/*`;
- `routes/financiero/tesoreria.php`;
- `routes/tenant.php`, `routes/public.php`, `routes/web.php`;
- `resources/js/Pages/*` and `resources/js/Layouts/*`;
- Spanish model and page names such as `Predio`, `Avaluo`, `Estatuto`,
  `Descuento`, `Interes`, `PazYSalvo`, and `FacturaPredial`.

The 0.2 branch replaces this with separated subapps and clearer English domain
modeling. The old branch remains useful when checking behavior that has not yet
been ported. It is not a reason to introduce new 0.1 names or placement.

## Practical Rule for New Developers

Before changing code, answer these questions:

1. Which subapp owns this behavior: Admin, Private, Public, or Shared?
2. Is this new 0.2 work, a legacy compatibility patch, or a migration of 0.1
   behavior?
3. Is the feature central-database behavior or tenant-database behavior?
4. Is the code working with public/citizen data, private tenant staff data, or
   platform admin data?
5. Does the implementation use the new English domain model, or is it
   accidentally copying old 0.1 names?
6. What test or manual verification proves the intended behavior still works?

If any answer is unclear, stop and read the relevant docs before coding.
