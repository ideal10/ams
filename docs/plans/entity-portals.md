# Plan: Office/Counter portals, Admin flattening and entity hierarchy (`feature/entity-portals`)

Planned only. Branch from `main` after `feature/tenant-settings` merges and re-plan in detail against the merged state.

## Vocabulary

AMS is organised as **portals**: user-facing areas, each with one single-word name.

| Portal | Replaces | Audience | Host | URL prefix |
|---|---|---|---|---|
| `Site` | (from `feature/ideal10-site-merge`) | Prospects and visitors; the entity directory links into each entity's Office and Counter | central domains | none |
| `Admin` | `Admin` | Platform operators | `APP_ADMIN_DOMAINS` | none (domain-routed) |
| `Office` | `Private` | Entity staff, with roles assigned by the entity admin | tenant domains | `/office` |
| `Counter` | `Public` | General public: invoices, accounts and other information each entity publishes | tenant domains | none (unchanged) |

An **entity** is the tenant, normally a township or one of its dependencies. `Shared` stays as the frontend-only shared-code name.

## 1. Flatten `app/Admin` into `app/`

Admin code (13 files) is central platform code that every portal uses, such as `AdminUser`, `ElectronicPaymentSetting` and tenant management. A separate module adds nothing. Move it into the root namespaces:

- `app/Admin/Models/*` → `app/Models/` (`AdminUser`, `ElectronicPaymentSetting`);
- `app/Admin/Http/Controllers/*` → `app/Http/Controllers/` (including `Auth/AuthenticatedSessionController`);
- `app/Admin/Http/Requests/*` → `app/Http/Requests/`;
- `app/Admin/Http/Middleware/HandleInertiaRequests` → `app/Http/Middleware/HandleInertiaRequests`, next to `HandleInertiaRequestsBase`.

Update every `App\Admin\` reference, including the 9 outside `app/Admin` (for example `CreateAdminUser`, `Tenant`, `AuditsChanges` and the Treasury e-collect/Wompi services), plus tests, factories, the morph map and persisted FQCNs (see §3). `routes/admin`, `resources/js/admin`, the `admin.` route names, the guard and the `admin.web|api` middleware groups keep their names. Only the PHP namespace changes.

## 2. Rename the portals: `Private` → `Office`, `Public` → `Counter`

Use separate commits for each portal, done with scripted `git mv` and sed.

- **PHP**: `app/Private` → `app/Office` (234 files) and `app/Public` → `app/Counter` (13). Rename the matching tests, factories and phpunit suites.
- **Models and tables**: `PrivateUser` → `OfficeUser` and `PublicUser` → `CounterUser`. A new incremental tenant migration renames `private_users` → `office_users` and `public_users` → `counter_users`, along with their FKs, indexes and password-reset/session references. Do not edit the baseline migration.
- **Auth**: rename guards `private|public` → `office|counter`, providers `private_users|public_users` → `office_users|counter_users`, and the matching password brokers in `config/auth.php`.
- **Routing**: `routes/private` → `routes/office` and `routes/public` → `routes/counter`. In `bootstrap/app.php`:
  - rename the middleware groups `private.web|api` → `office.web|api` and `public.web|api` → `counter.web|api`;
  - change route name prefixes to `office.` / `office.api.` / `counter.` / `counter.api.`;
  - update the unauthenticated redirect (path `office` → `office.login`, default `counter.login`) and the flash-key/route-name prefix match.
- **Frontend**: `resources/js/private|public` → `resources/js/office|counter`. This also covers the entries (`private.ts`, `public.ts`), CSS, Vite inputs, `config/inertia.php`, the Inertia root views, `@/private` / `@/public` imports and the regenerated Wayfinder output.
- **Config and lang**: `config/private.php` → `config/office.php` and `lang/es_CO/private.php` → `lang/es_CO/office.php`. Renamed env vars keep the old key as a fallback for one release.
- **Docs and agents**: update `docs/`, `CLAUDE.md`, `AGENTS.md`, `.ai/guidelines` and the PR template. Rewrite the "Subapp Names" rule in `docs/naming-and-language.md` to a "Portal Names" rule (`Site`, `Admin`, `Office`, `Counter`, plus `Shared` for frontend only), list `Private`/`Public` as legacy names that must not be used, and add a `docs/refactor-changelog.md` entry.

## 3. Persisted class names

A data migration rewrites stored FQCNs (`App\Admin\Models\*`, `App\Private\…`, `App\Public\…`) in polymorphic columns: Spatie permission `model_has_roles` / `model_has_permissions`, activitylog `subject_type` / `causer_type`, notifications, personal access tokens and any audit tables. Register a morph map with stable aliases (`admin_user`, `office_user`, `counter_user`, …) so later renames never touch data again.

## 4. URLs

- **Office**: fully migrate `/private/*` → `/office/*`, including `/private/api/*` → `/office/api/*`, embed login and the Financiero bridge. Update the `financiero` submodule client and deploy both together. The only compatibility aliases are the e-collect ERP agent endpoints; take the exact list from `route:list` filtered by `ecollect`.
- **Counter**: URLs stay prefix-less, as they are today (`/`, `/login`, `/api/*`). Only the route names, guard and code namespace change.
- **Site vs Counter**: both are prefix-less but never collide, because Site serves central domains and Counter serves tenant domains. Add a test that asserts this host split.

## 5. Entities and portals

- **Schema**: an incremental central migration adds:
  - `entity_levels` (name, ordering);
  - `entities` (`tenant_id` unique, `parent_id` self-FK, `entity_level_id`, name, code, `is_active`), which forms a hierarchy across tenants;
  - `entity_portals` (`entity_id`, `type` `office|counter`, `enabled`, domains, branding JSON, enabled modules via Pennant).
- **Backfill**: one entity per existing tenant, with both portals enabled.
- **Admin**: entity CRUD with parent and level selectors, plus a portal configuration screen.
- **Site directory**: list active entities and link to the enabled Office/Counter portals.
- **Shared Inertia props**: the current entity and portal (name, branding, enabled modules).
- **Tests**: cycle prevention, level ordering, ancestors/descendants, a disabled portal returns 404, the e-collect alias still resolves, the old `/private/*` URLs return 404, and Counter URLs are unchanged.

## Sequencing

1. Flatten Admin, then the persisted-FQCN migration and morph map.
2. Rename Private → Office (code, then tables and guards, then URLs, with the financiero client update).
3. Rename Public → Counter (code, tables, guards; no URL change).
4. Entities and portals schema, Admin CRUD and the Site directory.
5. Docs and naming rules.

Will be re-planned in detail against the merged state of `main` (and `feature/ideal10-site-merge`, which introduces `Site` and domain-routed Admin).
