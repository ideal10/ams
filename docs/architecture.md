# Architecture

AMS 0.2 is organized around the Admin console, the tenant portals (Office and
Counter), and tenancy. The architectural goal is to avoid the 0.1 pattern where
central admin, tenant staff, public pages, treasury logic, and shared UI all
lived in broad top-level folders.

## Architectural Principles

1. Separate by user surface first.
2. Keep tenant behavior tenant-aware by default.
3. Keep central platform behavior out of tenant route groups.
4. Name domain concepts explicitly.
5. Push calculations and integration workflows into services instead of
   controllers.
6. Use shared code intentionally, not as a dumping ground.
7. Leave unmigrated code visibly quarantined.

## Admin, Portal, and Shared Boundaries

### Admin

Admin is the central console for platform maintainers and internal central
operations.

Backend:

- namespace: the top-level app namespaces (`App\Http\Controllers`,
  `App\Http\Requests`, `App\Http\Middleware`, `App\Models`); there is no
  `App\Admin` namespace;
- routes: `routes/admin`;
- middleware group: `admin.web`;
- auth guard: `admin`;
- root Inertia view: `resources/views/admin.blade.php`;
- frontend entry: `resources/js/admin.ts`;
- frontend tree: `resources/js/admin`.

Current responsibilities:

- admin authentication;
- dashboard shell;
- tenant CRUD;
- tenant domains;
- entities (`/admin/entities`) and entity levels (`/admin/entity-levels`),
  including each entity's portal switches;
- the tenants list (`/admin/tenants`) and the tenant features
  (`/admin/funcionalidades`), described below;
- central admin users;
- the command runner (`/admin/command-runs`), described below.

#### Tenants and features

- Entidades → Tenants (`TenantController@index`, permission `entities.view`,
  the same row of the roles matrix as the directory) lists every tenant with
  its id (copy button), entity, domains and how many `TenantFeature`s it has
  on. A tenant's card switches its features and links to its entity and to
  the command runner (`?tenant=<id>` starts a script for it). Tenants are
  still created and edited from their entity.
- Sistema → Funcionalidades (`TenantFeatureController`, permissions
  `tenant-features.view` and `tenant-features.update`) is the tenant ×
  feature matrix. Switches are collected in the browser and saved together
  with the user's password (`PUT /admin/funcionalidades`, `changes[]` of
  `{tenant_id, feature, on}`); the Tenants card saves single switches there
  too. Columns of features in `FEATURES_FORCE_OFF` are locked. A feature
  turned on without the ones it `requires()` (or `recommends()`) gets a
  warning, not a refusal.
- Every switch, from the Admin or `tenants:feature`, goes through
  `App\Services\TenantFeatureSwitcher`: turning `tenant-settings` on runs
  `tenants:copy-settings` for the tenant first and leaves the feature off if
  the copy fails; the Admin refuses features forced off (the command can
  still store them); each real change is logged on the tenant in the
  central activity log (Auditoría, section Tenants) with who made it.
  Changes that cannot be applied are reported in the error flash; the rest
  are saved.

#### Command runner

Runs artisan commands, artisan scripts and PHP scripts on the server from the
browser, so maintenance does not need a shell on the VPS or `docker exec`.

- Always on for Admin users. `ADMIN_COMMAND_RUNNER_USERS` (comma-separated
  usernames) limits it to some of them; for everyone else its routes answer
  404 and the menu hides it. Settings live in `config/admin.php`.
- Every run asks for the user's password and is kept, with who ran it, what,
  its exit code and its output (cut at 1 MB), in the central
  `admin_command_runs` table (`AdminCommandRun`). The table is the audit log.
- Runs go through the queue (`RunAdminCommand`, never retried) and execute in
  a separate PHP process with a timeout (`ADMIN_COMMAND_RUNNER_TIMEOUT`,
  default 900 seconds), so a queue worker must be running. The show page
  polls the output every second.
- An artisan run is `php artisan <command> <arguments> --no-interaction`; the
  arguments are split like a shell would split them, but no shell runs, so
  they cannot chain other programs. Interactive or endless commands
  (`tinker`, `serve`, `queue:work`, ...) are not offered.
- A script run is several artisan commands, one per line (blank lines and
  `#` comments are skipped; a leading `php artisan ` or `artisan ` is
  dropped). It is one run with one password confirmation: each line runs as
  its own artisan process, in order, under a `$ artisan <line>` header in the
  output, and the run stops at the first line that fails, noting how many
  lines were skipped. Every line is checked before anything runs; errors
  name the line. The timeout covers the whole script. The script is sent as
  `script` and kept in the `code` column. The index page also carries each
  command's arguments and options (`help`), the tenants, entities (slug,
  name, tenant) and tenant features, for the script editor.
- The script is the default kind. Its editor
  (`resources/js/admin/components/command-runner/CommandScriptEditor.vue`,
  CodeMirror 6, loaded on demand so it stays out of the other pages) colours
  the line grammar, suggests commands, their options and arguments, tenant
  ids after `--tenant=`, feature names and entity slugs (Ctrl+Space), shows
  a command's or option's help on hover, and underlines unknown commands
  with "¿Quiso decir …?". The side panel (`InsertPanel.vue`) inserts tenant
  ids, entity slugs, feature names and templates at the cursor. Validation
  errors come back under `script` and per line under `script.<line>`.
- A script run's page splits the output by its `$ artisan` headers into one
  collapsible section per line, marked OK, Falló or Omitido (from the
  runner's `Stopped at line N` note).
- A PHP run is fed on standard input to `php`, which boots the app first and,
  if a tenant was chosen, initializes it. Nothing is written to disk and
  nothing is `eval`ed in the web or worker process.
- There is no raw shell, by decision (2026-12-21). Anyone who can sign in to
  Admin with the runner enabled can still run any PHP in the app, so keep it
  off where it is not needed and Admin passwords strong.

Admin must not depend on tenant database state unless a feature explicitly
performs cross-tenant diagnostics or maintenance. Normal tenant business logic
belongs in Office or Counter.

### Office

Office is the tenant staff portal: dashboards and tenant operational workflows.

Backend:

- namespace: `App\Office`;
- routes: `routes/office`;
- middleware group: `office.web` or `office.api`;
- auth guard: `office`;
- tenancy middleware: enabled;
- root Inertia view: `resources/views/office.blade.php`;
- frontend entry: `resources/js/office.ts`;
- frontend tree: `resources/js/office`.

Current responsibilities:

- treasury staff workflows;
- property search and detail views for staff;
- property tax assessment, invoice, and account statement flows;
- treasury settings;
- background jobs under tenant context;
- human resources/payroll import code, while that module remains active
  (Office modules such as treasury and human resources are Pennant features
  scoped to the entity, `App\Enums\OfficeModule`; disabled modules are hidden
  from Office navigation);
- a JSON API subtree for the Financiero bridge (see below) — this is the one
  place Office intentionally serves a non-Inertia, server-to-server API
  rather than staff-facing pages.

#### Financiero Bridge

financiero (this app's legacy predecessor, still running in parallel under
`financiero` for domains not yet migrated into AMS 0.2)
integrates with AMS over authenticated HTTP, not direct database access. This
lives entirely inside Office:

- guard `financiero_service` (`config/auth.php`), backed by the central-schema
  `App\Models\FinancieroServicePrincipal` (Sanctum tokens, scoped abilities);
- controllers under `app/Office/Http/Controllers/Api/Financiero/{Content,PropertyTax,HumanResources}/`,
  routed under `/office/api/financiero/*` in `routes/office/api.php`;
- an embed-login exception: `GET /office/embed/login` sits outside
  `auth:office` (it establishes the session) but still inside the `office`
  route group and `tenancy` middleware.

See `docs/current-state.md` and `docs/gaps.md` §6 for the full route/controller
inventory and remaining migration work (several legacy call sites still use
raw `Tenant::legacyDatabase()` instead of the bridge).

Office code may assume a tenant has been initialized when running under
Office routes. It should not assume a central admin user exists.

### Counter

Counter is the citizen-facing tenant portal.

Backend:

- namespace: `App\Counter`;
- routes: `routes/counter`;
- middleware group: `counter.web`;
- auth guard: `counter`;
- tenancy middleware: enabled;
- root Inertia view: `resources/views/counter.blade.php`, or
  `resources/views/counter-tailwind.blade.php` for tenants with the
  `counter-restyle` feature on (chosen per request by the Counter Inertia
  middleware);
- frontend entry: `resources/js/counter.ts` (Bootstrap) or
  `resources/js/counter-tailwind.ts` (IDEAL.10 Tailwind design);
- frontend tree: `resources/js/counter` (the Tailwind pages, layout and
  components are under `resources/js/counter/tailwind`; see
  `docs/frontend-guide.md`).

Current responsibilities:

- tenant public home page;
- public registration and login scaffolding;
- public property-tax search;
- public property detail;
- payment review pages.

Counter code must be stricter about data exposure than Office code. Counter
responses should not expose internal IDs, staff-only state, credentials, or
full sensitive owner data unless a product decision explicitly requires it.
Use `App\Counter\Services\SensitiveDataTransformer` or equivalent Counter-layer
transformers where necessary.

### Site

Site is the IDEAL.10 marketing website, served on the admin domains
(`tenancy.admin_domains`, `ideal-10.com` in production) next to Admin. It
replaced the standalone ideal-10.com app (see `docs/plans/ideal10-site-merge.md`).

The Site lands dark: its routes are registered only on admin domains also
listed in `APP_SITE_DOMAINS` (`tenancy.site_domains`, empty by default;
`App\Site\Support\SiteDomains`). The other admin domains keep main's AMS
welcome page at `/` (`App\Http\Controllers\WelcomeController`, route
`admin.welcome`), unknown URLs get the framework 404 instead of the Site's,
and code outside the Site that links to Site routes falls back (unknown
tenant hosts go to the welcome page, mail footers link it, WhatsApp links
open the chat directly).

Backend:

- namespace: `App\Site`;
- routes: `routes/site/web.php`, names `site.*`; public URLs stay Spanish
  (`/nosotros`, `/contacto`, `/ideal-10`, `/enlaces_de_interes`,
  `/componentes/{slug}`) because they predate the merge;
- middleware group: `site.web` (`web` + Site Inertia middleware, no tenancy, no
  auth);
- root Inertia view: `resources/views/site.blade.php`;
- frontend entry: `resources/js/site.ts` (+ `resources/css/site.css`,
  Tailwind 4);
- frontend tree: `resources/js/site`;
- server-side rendering: `resources/js/ssr.ts`, Site pages only (see below).

Current responsibilities:

- marketing pages whose content is edited in the Admin (services, clients,
  product modules, interest links, support phones);
- the contact form (validates only; delivery is a known follow-up);
- cookieless page-view and WhatsApp-click counting (`App\Site\Support\VisitTracker`,
  `site_visits`, pruned after 13 months);
- the 404 page for every unmatched URL on an admin domain (Admin included).

Site pages are rendered on the server so search engines and link previews get
the content. `App\Site\Support\SiteSsrGateway` replaces Inertia's gateway and
only dispatches requests the Site middleware marked; Admin, Private and Public
are always rendered in the browser. Run the renderer with
`php artisan inertia:start-ssr` after `npm run build` (which builds both the
client and `bootstrap/ssr/ssr.js`); without it, pages fall back to browser
rendering.

### Shared

Shared is for reusable frontend code that is safe across Admin and the portals.

Frontend path:

- `resources/js/shared`.

Appropriate shared code:

- generic table and pagination components;
- alert and flash message rendering;
- formatting utilities;
- common types such as timestamps, pagination, soft deletes, tenants/domains;
- route/action helper plugins that are portal-agnostic.

Do not put Admin- or portal-specific business components in shared. A component is not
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

Office routes:

- use `office.web` for web pages and `office.api` for APIs;
- are tenant-aware through the `tenancy` middleware group;
- use URL prefix `office` (`office/api` for APIs);
- use route name prefix `office.` (`office.api.` for APIs);
- live under `routes/office`.

The pre-rename API aliases kept are under `/private/api/v1/...`: the eCollect
agent (`routes/office/ecollect.php`) and the eCollect and Wompi payment
confirmations (`routes/office/electronic-payments.php`), route names
`office.api.legacy.v1.*`.

Counter routes:

- use `counter.web`;
- are tenant-aware through the `tenancy` middleware group;
- have no URL prefix (they live at `/`);
- use route name prefix `counter.`;
- live under `routes/counter`.

Office and Counter web routes are gated by the tenant's entity (central
`entities` table, `Tenant::entityRecord()`): `EnsurePortalIsEnabled` answers 404
when the entity is inactive, the tenant has no entity, or the portal's switch
(`is_office_enabled` / `is_counter_enabled`) is off. API routes are not gated.

Each entity has one optional `subdomain` (a DNS label) shared by its
Financiero deployment and its AMS host; with a tenant it must be one of the
tenant's domain labels. Links to an entity's systems are built from it and
the environment, never stored: `Entity::financieroUrl()`
(`{FINANCIERO_APP_SCHEME}://{subdomain}.{FINANCIERO_APP_HOST}`, plus a
non-default `FINANCIERO_APP_PORT`), `counterUrl()` and `officeUrl()` (the
subdomain on the first subdomain-tenancy domain, `/` and `/office`, null when
the portal is not served). `entity_links` only holds other systems (`website`,
`other`). `entities.is_listed` marks the active entities the public Site
directory lists (`Entity::listed()`).

Do not add new routes to removed 0.1 route files (`routes/web.php`,
`routes/tenant.php`, `routes/public.php`, `routes/financiero/*`). Those are
historical branch context, not 0.2 placement.

## Middleware Groups

Middleware groups are declared in `bootstrap/app.php`.

Important groups:

- `tenancy`: prevents access from central domains and initializes tenancy by
  subdomain.
- `admin.web`: web middleware plus Admin Inertia handling.
- `office.web`: web middleware, tenancy, maintenance protection,
  `EnsurePortalIsEnabled:office`, and Office Inertia handling.
- `counter.web`: web middleware, tenancy, maintenance protection,
  `EnsurePortalIsEnabled:counter`, `RedactPiiOnCounterRoutes`, and Counter
  Inertia handling.
- `office.api` and `counter.api`: API middleware, tenancy, and maintenance
  protection (no portal gate).

Admin intentionally does not use the tenant middleware group by default.

## Inertia Root Views and Shared Props

Admin and both portals extend `App\Http\Middleware\HandleInertiaRequestsBase`.

Base shared props (after flash key namespacing — see below):

- `flash.error`, `flash.warning`, `flash.success`, `flash.info`;
- `tenant`: tenant data if a tenant is initialized.

Flash keys are namespaced per Admin/portal using a `$flashPrefix` property on
each `HandleInertiaRequests` middleware:

- Admin: `admin.` — set flash keys as `admin.error`, `admin.success`, etc.
- Office: `office.` — set flash keys as `office.error`, `office.success`, etc.
- Counter: `counter.` — set flash keys as `counter.error`, `counter.success`, etc.
- Site: `site.` — set flash keys as `site.success`, etc.

This prevents flash messages set in one portal from leaking into another via the
shared session store. The `raw_error` key has been removed from shared props.

Admin and portal additions:

- Admin shares `auth.user` from the `admin` guard.
- Office shares `auth.user` from the `office` guard, `auth.permissions` (the
  catalog permissions the user holds, for hiding controls only), `navigation`
  (the modules the user can open and the current module's navbar, built on the
  server for that user), `navigationIndex` (every reachable link, sent once, for
  the shortcut search) and `isEmbedded`.
- Counter shares `auth.user` from the `counter` guard.
- Site shares `location` and `origin` (canonical and Open Graph URLs) and
  `supportPhones` (footer and WhatsApp button). Its asset version carries a
  `-site` suffix, so an Inertia visit between the Site and another subapp
  becomes a full page load.

Admin and each portal have their own Blade root:

- `admin.blade.php`;
- `office.blade.php`;
- `counter.blade.php`;
- `site.blade.php`.

Each root loads its own Vite inputs. Do not make a page depend on assets from
another Admin/portal entry.

## Frontend Entrypoints

Vite inputs:

- `resources/css/admin.css`;
- `resources/js/admin.ts`;
- `resources/css/office-tailwind.css`;
- `resources/js/office.ts`;
- `resources/css/counter.scss`;
- `resources/js/counter.ts`;
- `resources/css/site.css`;
- `resources/js/site.ts`;
- SSR entry: `resources/js/ssr.ts` (Site only, `vite build --ssr`).

Vue files under `resources/js/site` compile with preserved whitespace and
untouched absolute asset URLs (`/assets/img/...`), as ideal-10.com did, so the
ported pages render exactly as before; other subapps keep the default options.

The `@` alias points to `resources/js`.

Import examples:

- Admin page importing a layout:
  `@/admin/layouts/AdminLayout.vue`
- Office page importing shared table:
  `@/shared/components/Table.vue`
- Counter page importing Counter layout:
  `@/counter/layouts/Default.vue`

Do not import `@/office/*` from Counter or Admin, or `@/counter/*` from Office
or Admin. Use `@/shared/*` for stable cross-portal code.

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
- Counter pages receiving full Office model payloads without transformation.

When migrating, remove the smell in the target area instead of normalizing it.

