# Architecture

AMS 0.2 is organized around subapps and tenancy. The architectural goal is to
avoid the 0.1 pattern where central admin, tenant staff, public pages, treasury
logic, and shared UI all lived in broad top-level folders.

## Architectural Principles

1. Separate by user surface first.
2. Keep tenant behavior tenant-aware by default.
3. Keep central platform behavior out of tenant route groups.
4. Name domain concepts explicitly.
5. Push calculations and integration workflows into services instead of
   controllers.
6. Use shared code intentionally, not as a dumping ground.
7. Leave unmigrated code visibly quarantined.

## Subapp Boundaries

### Admin

Admin is for platform maintainers and internal central operations.

Backend:

- namespace: `App\Admin`;
- routes: `routes/admin`;
- middleware group: `admin.web`;
- auth guard: `admin`;
- root Inertia view: `resources/views/admin.blade.php`;
- frontend entry: `resources/js/admin.ts`;
- frontend tree: `resources/js/admin`.

Current responsibilities:

- welcome/admin landing;
- admin authentication;
- dashboard shell;
- tenant CRUD;
- tenant domains;
- central admin users.

Admin must not depend on tenant database state unless a feature explicitly
performs cross-tenant diagnostics or maintenance. Normal tenant business logic
belongs in Private or Public.

### Private

Private is for tenant staff dashboards and tenant operational workflows.

Backend:

- namespace: `App\Private`;
- routes: `routes/private`;
- middleware group: `private.web` or `private.api`;
- auth guard: `private`;
- tenancy middleware: enabled;
- root Inertia view: `resources/views/private.blade.php`;
- frontend entry: `resources/js/private.ts`;
- frontend tree: `resources/js/private`.

Current responsibilities:

- treasury staff workflows;
- property search and detail views for staff;
- property tax assessment, invoice, and account statement flows;
- treasury settings;
- background jobs under tenant context;
- human resources/payroll import code, while that module remains active;
- a JSON API subtree for the Financiero bridge (see below) — this is the one
  place Private intentionally serves a non-Inertia, server-to-server API
  rather than staff-facing pages.

#### Financiero Bridge

financiero (this app's legacy predecessor, still running in parallel under
`financiero` for domains not yet migrated into AMS 0.2)
integrates with AMS over authenticated HTTP, not direct database access. This
lives entirely inside Private:

- guard `financiero_service` (`config/auth.php`), backed by the central-schema
  `App\Models\FinancieroServicePrincipal` (Sanctum tokens, scoped abilities);
- controllers under `app/Private/Http/Controllers/Api/Financiero/{PropertyTax,HumanResources}/`,
  routed under `/private/api/financiero/*` in `routes/private/api.php`;
- an embed-login exception: `GET /private/embed/login` sits outside
  `auth:private` (it establishes the session) but still inside the `private`
  route group and `tenancy` middleware.

See `docs/current-state.md` and `docs/gaps.md` §6 for the full route/controller
inventory and remaining migration work (several legacy call sites still use
raw `Tenant::legacyDatabase()` instead of the bridge).

Private code may assume a tenant has been initialized when running under
private routes. It should not assume a central admin user exists.

### Public

Public is for citizen-facing tenant pages.

Backend:

- namespace: `App\Public`;
- routes: `routes/public`;
- middleware group: `public.web`;
- auth guard: `public`;
- tenancy middleware: enabled;
- root Inertia view: `resources/views/public.blade.php`;
- frontend entry: `resources/js/public.ts`;
- frontend tree: `resources/js/public`.

Current responsibilities:

- tenant public home page;
- public registration and login scaffolding;
- public property-tax search;
- public property detail;
- payment review pages.

Public code must be stricter about data exposure than Private code. Public
responses should not expose internal IDs, staff-only state, credentials, or
full sensitive owner data unless a product decision explicitly requires it.
Use `App\Public\Services\SensitiveDataTransformer` or equivalent public-layer
transformers where necessary.

### Shared

Shared is for reusable frontend code that is safe across subapps.

Frontend path:

- `resources/js/shared`.

Appropriate shared code:

- generic table and pagination components;
- alert and flash message rendering;
- formatting utilities;
- common types such as timestamps, pagination, soft deletes, tenants/domains;
- route/action helper plugins that are subapp-agnostic.

Do not put subapp-specific business components in shared. A component is not
shared just because two pages currently use similar markup. It should have a
stable, domain-neutral contract before moving to `shared`.

## Route Registration

Routes are registered in `bootstrap/app.php`, not in the old Laravel 0.1
pattern.

Admin routes:

- registered for each central domain from `config('tenancy.central_domains')`;
- use `admin.web`;
- use route name prefix `admin.`;
- live under `routes/admin`.

Private routes:

- use `private.web` for web pages and `private.api` for APIs;
- are tenant-aware through the `tenancy` middleware group;
- use URL prefix `private`;
- use route name prefix `private.`;
- live under `routes/private`.

Public routes:

- use `public.web`;
- are tenant-aware through the `tenancy` middleware group;
- have no `public` URL prefix by default;
- use route name prefix `public.`;
- live under `routes/public`.

Do not add new routes to removed 0.1 route files (`routes/web.php`,
`routes/tenant.php`, `routes/public.php`, `routes/financiero/*`). Those are
historical branch context, not 0.2 placement.

## Middleware Groups

Middleware groups are declared in `bootstrap/app.php`.

Important groups:

- `tenancy`: prevents access from central domains and initializes tenancy by
  subdomain.
- `admin.web`: web middleware plus Admin Inertia handling.
- `private.web`: web middleware, tenancy, maintenance protection, and Private
  Inertia handling.
- `public.web`: web middleware, tenancy, maintenance protection, and Public
  Inertia handling.
- `private.api` and `public.api`: API middleware plus tenancy.

Admin intentionally does not use the tenant middleware group by default.

## Inertia Root Views and Shared Props

All subapps extend `App\Http\Middleware\HandleInertiaRequestsBase`.

Base shared props (after flash key namespacing — see below):

- `flash.error`, `flash.warning`, `flash.success`, `flash.info`;
- `tenant`: tenant data if a tenant is initialized.

Flash keys are namespaced per subapp using a `$flashPrefix` property on each
subapp's `HandleInertiaRequests` middleware:

- Admin: `admin.` — set flash keys as `admin.error`, `admin.success`, etc.
- Private: `private.` — set flash keys as `private.error`, `private.success`, etc.
- Public: `public.` — set flash keys as `public.error`, `public.success`, etc.

This prevents flash messages set in one subapp from leaking into another via the
shared session store. The `raw_error` key has been removed from shared props.

Subapp additions:

- Admin shares `auth.user` from the `admin` guard.
- Private shares `auth.user` from the `private` guard, `auth.permissions` (the
  catalog permissions the user holds, for hiding controls only), `navigation`
  (the modules the user can open and the current module's navbar, built on the
  server for that user), `navigationIndex` (every reachable link, sent once, for
  the shortcut search) and `isEmbedded`.
- Public shares `auth.user` from the `public` guard.

Each subapp has its own Blade root:

- `admin.blade.php`;
- `private.blade.php`;
- `public.blade.php`.

Each root loads its own Vite inputs. Do not make a page depend on assets from
another subapp entry.

## Frontend Entrypoints

Vite inputs:

- `resources/css/admin.scss`;
- `resources/js/admin.ts`;
- `resources/css/private.scss`;
- `resources/js/private.ts`;
- `resources/css/public.scss`;
- `resources/js/public.ts`.

The `@` alias points to `resources/js`.

Import examples:

- Admin page importing a layout:
  `@/admin/layouts/Default.vue`
- Private page importing shared table:
  `@/shared/components/Table.vue`
- Public page importing public layout:
  `@/public/layouts/Default.vue`

Do not import `@/private/*` from Public or Admin, or `@/public/*` from Private
or Admin. Use `@/shared/*` for stable cross-subapp code.

## Frontend Navigation

Use Laravel Wayfinder for all frontend navigation and form actions. Import
generated action functions from `@/actions/` (controllers) or `@/routes/`
(named routes). Do not construct URL strings manually or use the `route()`
Ziggy helper in new Vue pages. Pass Wayfinder action objects directly to
`<Link href="...">` and `<Form action="...">` without extracting `.url`.

## Backend Layering

Use the following layering when adding or migrating features:

1. Routes define public shape and route names.
2. Controllers handle request flow, authorization, validation delegation, and
   response composition.
3. Form requests validate input for non-trivial writes.
4. Models represent persisted domain state and relationships.
5. Services perform workflows, calculations, integrations, imports, and
   persistence orchestration that does not belong in a controller.
6. Jobs execute long-running or queued work.
7. Policies protect model actions.
8. Views or Inertia pages render UI.

Do not put calculation rules in Vue pages. Do not put database-heavy workflows
in Vue. Do not make controllers the only place a business process can be reused
or tested.

## Current Architectural Smells to Avoid

These exist because the refactor is incomplete. Do not copy them into new code:

- controller methods returning `back()` as placeholders;
- commented legacy route blocks;
- empty files used as placeholders;
- `pages_` legacy page directories;
- old Spanish class names for new behavior;
- references to removed 0.1 controllers or helpers;
- business logic hidden inside Vue pages;
- public pages receiving full private model payloads without transformation.

When migrating, remove the smell in the target area instead of normalizing it.

