# Plan: Office/Counter portals, Admin flattening and entity hierarchy (`feature/entity-portals`)

Planned only. This branch lands first, directly on `main`, and gets re-planned in detail against the current `main` before implementation. It is the bottom of a four-branch stack: `feature/tenant-settings`, then `feature/ideal10-site-merge`, then `feature/ideal10-oauth-sso` land after it as separate releases. The order, the shared entity model and the stacking rules are in `docs/plans/ideal10-ecosystem.md`, which lives on this branch.

## Vocabulary

AMS is organised as **portals**: user-facing areas, each with one single-word name.

| Portal | Replaces | Audience | Host | URL prefix |
|---|---|---|---|---|
| `Site` | (added later by `feature/ideal10-site-merge`) | Prospects and visitors; its entity directory links into each entity's Office and Counter | `APP_ADMIN_DOMAINS` | none |
| `Admin` | `Admin` | Platform operators | central domains (`APP_ADMIN_DOMAINS` once site-merge lands) | `/admin` today (site-merge keeps it) |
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
- **Central vs Counter**: both are prefix-less but never collide, because the central directory (`/`, and later the Site) serves central domains and Counter serves tenant domains. Add a test that asserts this host split.

## 5. Entities

- **Schema**: an incremental central migration adds:
  - `entity_levels` (name, ordering);
  - `entities` (`tenant_id` nullable unique, `parent_id` self-FK, `entity_level_id`, `name`, `slug` unique, `code`, `is_active`, `is_office_enabled`, `is_counter_enabled`, `branding` JSON with `logo` and colors), which forms a hierarchy across tenants.
- **One entity table for the whole ecosystem.** `entities` is the only central entity table. `feature/ideal10-site-merge` later merges ideal-10.com's directory entities into it, adding `client_id` and `entity_links` (product links) through its own incremental migration, so do not add directory or product columns here. An entity may exist without a tenant (a directory-only or Financiero-only organization); `slug` is what the ideal-10 importer matches on. Enabling Office or Counter requires a tenant (validation and a check in the portal guard).
- **No separate portals table.** Portal hosts come from the existing tenancy `domains` table: Office and Counter share an entity's domains and are told apart by the `/office` prefix. Feature modules are Pennant flags scoped to the entity, not a column.
- **Backfill**: one entity per existing tenant, with both portals enabled. `name` comes from the tenant's display name and `slug` from its first subdomain.
- **Admin**: entity CRUD with parent and level selectors, an optional tenant (attach an existing tenant or create one, with its domains), portal on/off toggles, branding, and the entity's Pennant modules. This replaces the Tenants pages as the operator's entry point; keep it in the current Bootstrap Admin, since site-merge restyles it into the ideal-10 shell.
- **Central directory**: `WelcomeController` / `Welcome.vue` (today's `/` on central domains) lists active entities from `entities` only, with links to their enabled Office/Counter portals, instead of reading identity columns from `tenants`. This frees `feature/tenant-settings` to move those columns. site-merge later replaces this page with the Site directory.
- **Portal guard**: middleware on the `office.*` and `counter.*` groups returns 404 when the current entity has that portal disabled.
- **Shared Inertia props**: the current entity (name, branding, enabled portals, active Pennant modules).
- **Tests**: cycle prevention, level ordering, ancestors/descendants, a disabled portal returns 404, the e-collect alias still resolves, the old `/private/*` URLs return 404, Counter URLs are unchanged, an entity without a tenant cannot enable a portal, and the central directory renders without entering any tenant.

## Production rollout

Migrations handle schema, table renames, persisted FQCNs and the entity backfill. Everything else is listed here.

**Before deploy**

1. Back up the central and all tenant databases. Table renames and the FQCN rewrite are not trivially reversible.
2. Schedule the deploy off-hours and tell entity staff to expect a sign-in. Renamed guards invalidate every session and remember-me cookie (`login_private_*`, `remember_private_*`, `*_public_*`), so all Office and Counter users are logged out.
3. Drain the queue (skip if production uses `sync`). Queued and failed job payloads serialize `App\Admin|Private|Public\…` class names and fail after the rename.
4. Confirm there are no pending eCollect transactions and no Wompi merchant still sending events to `/private/api/...`. The webhook URLs move to `/office/api/...` and no alias is kept.
5. Prepare the matching `financiero` client release, which calls `/office/api/*`.

**Deploy**

6. Deploy AMS and `financiero` together.
7. Run central migrations, then tenant migrations for every tenant, then the entity backfill.
8. Clear and rebuild caches: `optimize:clear`, then `optimize`, plus `permission:cache-reset`, because the role and permission model types changed.

**After deploy**

9. Rename `PRIVATE_EMBED_DEFAULT_ROLE` → `OFFICE_EMBED_DEFAULT_ROLE` in the production `.env`. The fallback covers the gap; remove the fallback in the next release.
10. Update the Wompi events URL in each entity's merchant dashboard to `/office/api/v1/electronic-payments/wompi/{electronicPayment}/webhook`.
11. Ask eCollect to move the ERP agent to the `/office/api/v1/ecollect/*` URLs so the compatibility aliases can be dropped later.
12. Smoke test: Admin login, Office login and a Treasury screen, Counter home and property-tax lookup, the financiero bridge, and the central directory links.

Old `/private/*` links (bookmarks, already-sent emails) will return 404. That is accepted for now; no redirects or webhook aliases are planned.

No Caddy or container changes are needed: neither has path-specific rules.

## Implementation decisions (2026-12-05)

- **Morph map first, with final aliases.** `Relation::enforceMorphMap()` is registered before any rename, using the post-rename aliases (`admin_user`, `office_user`, `counter_user`, …). One central and one tenant migration rewrite every stored FQCN to its alias, so later renames are code-only. Covered columns: central `activity_log` (subject/causer) and `personal_access_tokens.tokenable_type`; tenant `activity_log`, `model_has_roles` / `model_has_permissions.model_type`, `personal_access_tokens.tokenable_type`, `electronic_payments.payable_type`, and the `document_type`, `assessable_type` and `parent_concept_type` morph columns.
- **Import-only edits to existing migrations**, the baseline included, are allowed for the renamed classes (`use App\Private\…` → `use App\Office\…`, `new PrivateUser` → `new OfficeUser`), so fresh databases still migrate. No schema changes go into existing migrations.
- **Entity backfill is a migration**, idempotent, so the rollout's "migrations handle everything" holds.
- **financiero** is changed on its own `feature/entity-portals` branch in the submodule (rebased onto financiero's `main` on 2026-12-10; it started from `origin/master`): `ams/Helpers.php` (`AMS_API_PATH`), `ams/Embed.php` (embed login URL), `.env.example` and the client tests. The AMS commit bumps the submodule pointer; both deploy together.

- **Treasury ledger (restack of 2026-12-17).** The branch now sits on `feature/treasury-transaction-interim-log`, whose ledger and Financiero posting log (`App\Office\…\Ledger`, `…\Financiero`) were renamed with everything else. Their six models have aliases (`taxpayer_account`, `transaction`, `transaction_line`, `ledger_event`, `financiero_posting`, `financiero_posting_attempt`). The tenant FQCN migration also rewrites `treasury_transactions.source_type`, `treasury_ledger_events.source_type` and `financiero_postings.postable_type`, plus the class-name prefix of `treasury_transactions.idempotency_key`, `financiero_postings.idempotency_key` and `treasury_ledger_events.stream`, so an event recorded before the rename is not recorded again. It skips the ledger tables when they are missing (a rollback on a database that ran the renames first drops them first). `TreasuryLedgerMigrationsTest` checks that a database that ran the ledger migrations before the renames (production) and one that ran them after (staging) end with the same schema and rows.

## Implementation notes (2026-12-06)

Where the implementation narrows or adjusts §5:

- **The portal guard covers web routes only.** `EnsurePortalIsEnabled` runs on the `office.web` and `counter.web` groups. The `office.api` routes keep serving the eCollect and Wompi webhooks and the financiero bridge whatever the switches say.
- **Disabled Office modules are hidden, not blocked.** A module whose Pennant flag is off disappears from Office navigation; its routes still answer to users whose permissions allow them. Flags default to on and live in the central `features` table, scoped to the `entity` morph alias.
- **Admin attaches existing tenants only.** Creating a tenant from the entity form is deferred; the Tenants pages stay, with Entidades and Niveles de entidad listed first in the Admin nav.
- **Hierarchy helpers walk the tree in PHP** (`ancestors()`, `descendants()`, `wouldCreateCycleWith()`), which is enough at the current number of entities.
- **`Tenant::entityRecord()`, not `entity()`.** `tenants` still has an `entity` text column (the legal name), which shadows a relation of that name. `feature/tenant-settings` moves that column into the tenant database; after that the relation can be renamed to `entity()`.
- **`Entity` and `EntityLevel` use stancl's `CentralConnection`**, because tenant requests (portal guard, shared props, navigation) read them while the tenant connection is the default.
- `routes/public` was also moved to `routes/counter`.

## Sequencing

Each item is one commit; every phase ends with Pint and the affected suites.

0. Worktree environment and a baseline full-suite run.
1. Morph map with final aliases, FQCN → alias data migrations (central, tenant), tests.
2. Flatten Admin (13 files, external references, routes, tests, factories).
3. Private → Office:
   1. code (`app`, tests, factories, seeders, phpunit suites, migration imports, config and lang);
   2. tenant migration `private_users` → `office_users`;
   3. guards, providers, brokers, middleware groups, route names, redirect and flash keys;
   4. URLs `/office`, `/office/api`, e-collect agent aliases;
   5. frontend (entry, SCSS, root view, Vite, `config/inertia.php`, import alias, Wayfinder);
   6. financiero client and submodule bump.
4. Public → Counter: code; tenant migration `public_users` → `counter_users`; guards, route names and frontend (URLs unchanged).
5. Entities: schema and models; backfill migration; portal guard, Pennant scope and shared props; Admin entity CRUD; central directory on `entities`; tests.
6. Docs, naming rules and regenerated agent guidelines.
7. Pint, suites, build, PR; then restack `tenant-settings`, `ideal10-site-merge` and `ideal10-oauth-sso`.

Will be re-planned in detail against the merged state of `main`. `feature/ideal10-site-merge` (Site, domain-routed Admin, Tailwind) lands after this branch and tenant-settings, so nothing here depends on it; it adapts to the names and tables introduced here.
