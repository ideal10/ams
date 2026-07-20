# Developer Checklists

Use these checklists when implementing or reviewing AMS work.

## New Developer Onboarding

1. Read `docs/README.md`.
2. Read `docs/project-orientation.md`.
3. Read `docs/architecture.md`.
4. Read `docs/naming-and-language.md`.
5. Inspect `bootstrap/app.php`.
6. Inspect `app/Models/Tenant.php`.
7. Inspect `routes/admin/web.php`.
8. Inspect `routes/private/web.php` and `routes/private/web/treasury.php`.
9. Inspect `routes/public/web.php`.
10. Inspect `vite.config.ts`.
11. Inspect `resources/js/admin.ts`, `private.ts`, and `public.ts`.
12. Inspect `app/Private/Services/Treasury/PropertyTaxCalculationService.php`.
13. Inspect `app/Private/Calculators/Treasury/PropertyTax`.
14. Compare with `main` only after understanding the 0.2 direction.

## Before Starting a Task

1. Identify the subapp owner: Admin, Private, Public, or Shared.
2. Identify whether the task is new 0.2 work, legacy maintenance, migration, or
   compatibility.
3. Check if the target area is already migrated or still under `pages_`.
4. Check route names and middleware groups.
5. Check whether data is central or tenant-scoped.
6. Check if public data exposure is involved.
7. Check if old names need mapping to new domain names.
8. Decide where tests belong.

## Adding a Private Treasury Page

1. Add or confirm the route in `routes/private/web/treasury.php`.
2. Use a controller under `App\Private\Http\Controllers\Treasury`.
3. Use `Inertia::render()` with a path under `treasury/...`.
4. Add the Vue page under `resources/js/private/pages/treasury`.
5. Import `@/private/layouts/Default.vue`.
6. Import shared components only from `@/shared`.
7. Add/update TypeScript types under `resources/js/private/types/treasury`.
8. Use a local `routePrefix` constant.
9. Add authorization/policy checks for writes.
10. Add tests or document manual verification.

## Adding a Public Page

1. Add or confirm the route in `routes/public/web.php`.
2. Use a controller under `App\Public\Http\Controllers`.
3. Use `resources/js/public/pages`.
4. Import `@/public/layouts/Default.vue`.
5. Shape data explicitly for public use.
6. Do not pass tenant credentials, private notes, or full sensitive owner data.
7. Add a Public type if the payload differs from Private.
8. Verify the page under a tenant domain/subdomain.

## Adding an Admin Page

1. Add or confirm the route in `routes/admin/web.php`.
2. Use a controller under `App\Admin\Http\Controllers`.
3. Keep the route on a central domain.
4. Use `auth:admin` for protected routes.
5. Use `resources/js/admin/pages`.
6. Import `@/admin/layouts/Default.vue`.
7. Do not query tenant models unless the feature deliberately initializes
   tenancy.

## Adding a Treasury Setting

1. Create the model under `app/Private/Models/Treasury/PropertyTax` (unprefixed
   class name — see `docs/naming-and-language.md`).
2. Add date range traits if the setting is time-bound.
3. Add relationships to dependent settings.
4. Add controller under
   `app/Private/Http/Controllers/Treasury/Settings`.
5. Add pages under
   `resources/js/private/pages/treasury/settings/<setting>`.
6. Add TypeScript type under
   `resources/js/private/types/treasury/settings`.
7. Add factory/seeder data if needed.
8. Add calculation tests if the setting affects assessment.

## Adding a Calculation Rule

1. Identify the service that owns the rule.
2. Avoid putting the rule in a controller or Vue page.
3. Add or update model fields/settings.
4. Add tests for the rule in isolation.
5. Add tests for interaction with discounts/interest if applicable.
6. Verify persisted assessment details.
7. Document the rule if it changes calculation semantics.

## Migrating a 0.1 Feature

1. Read the 0.1 files on `main`.
2. Write down the behavior being preserved.
3. Map old Spanish names to new 0.2 names.
4. Decide whether old behavior should be preserved exactly or improved.
5. Place backend code in Admin, Private, or Public.
6. Place frontend code in the matching subapp.
7. Create compatibility adapters only at the boundary.
8. Remove or quarantine old pages/routes when the new path works.
9. Add tests around behavior, not just class existence.
10. Update docs if the migration establishes a new pattern.

## Code Review Checklist

1. Does the code live in the correct subapp?
2. Does it use 0.2 names?
3. Does it avoid copying 0.1 structure?
4. Are routes in the correct route file?
5. Are route names consistent?
6. Does tenant data run under tenancy?
7. Does Admin avoid accidental tenant dependencies?
8. Does Public avoid sensitive data leaks?
9. Are calculations in services?
10. Are tests focused on the risky behavior?
11. Are old `pages_` or commented legacy routes avoided?
12. Is documentation updated if conventions changed?

## Commit Scopes

When using Conventional Commit scopes, prefer scopes that communicate the
subapp and layer being changed:

| Scope | Use for |
| --- | --- |
| `app/backend` | shared Laravel backend code |
| `admin/backend` | Admin backend code |
| `admin/frontend` | Admin Vue/Inertia code |
| `private/backend` | Private backend code outside a specific module |
| `private/treasury` | Private Treasury domain, routes, services, models, and pages |
| `private/frontend` | Private Vue/Inertia code outside a specific module |
| `public/backend` | Public backend code |
| `public/frontend` | Public Vue/Inertia code |

Use no scope when a short unscoped message is clearer. Do not invent a narrow
scope unless it helps future readers understand the commit history.

## Red Flags

Investigate these immediately:

- new code under `app/Http/Controllers/Tesoreria`;
- new code under `app/Models/Tesoreria`;
- new Vue pages under `resources/js/Pages`;
- Public pages importing Private components or types;
- Admin routes using tenant models without explicit tenant initialization;
- calculation formulas in controllers or Vue pages;
- direct provider credentials in frontend code;
- route names hard-coded as strings in many places without a prefix constant;
- old commented routes re-enabled without migration;
- silent schema migration changes;
- no test or manual verification for property tax calculation changes.

## Migration Classification

Before starting any 0.1 → 0.2 migration task, classify the work:

**Direct Migration** — old behavior moves to a new subapp owner with minimal
logic change. Example: a Tesorería settings CRUD becomes a Private Treasury
settings controller + page. Expected work: rename classes, move files, update
routes and imports, add tests.

**Behavioral Rewrite** — old behavior depends on 0.1 structures that 0.2
intentionally replaces. Example: `Liquidacion` helper becomes assessment
calculators + persisted assessment details. Expected work: understand the 0.1
behavior on `main`, write down the business rule, implement against new
models/services, add calculator tests.

**Compatibility Adapter** — the system must temporarily talk to old databases,
external formats, or payment systems. Example: importing legacy `predio` data
into new `properties`/`property_records`/`property_owners`. Expected work:
isolate legacy language in an adapter or importer, convert to new models as
early as possible, document field mappings.

**Quarantine** — a legacy page or process is intentionally kept while the
target is not ready. Examples: `resources/js/private/pages_`,
`resources/js/public/pages_`, commented legacy routes in treasury routes file.
Expected work: do not expand quarantined code, keep route exposure explicit,
file a TODO.

## Refactor Completion Criteria

A migrated area is complete when:

- [ ] uses 0.2 namespace and frontend placement;
- [ ] uses new English domain language;
- [ ] reachable through the correct subapp route group;
- [ ] has no dependency on `pages_`;
- [ ] does not depend on commented legacy routes;
- [ ] uses services for non-trivial workflows;
- [ ] has meaningful tests or a documented manual verification path;
- [ ] does not leak data across Public/Private/Admin boundaries.
