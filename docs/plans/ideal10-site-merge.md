# Plan: Fold ideal-10.com into AMS (new Admin panel + marketing site on the central domain)

## Status (2026-12-21)

| Phase | State | Commits |
|---|---|---|
| 0 Safety net | Done: Playwright visual suite, 85 AMS + 35 ideal-10 pages x 3 viewports | `0e8192e4`, `f878544c`, `7b2e451e` and earlier harness commits |
| 1 Domains | Done: `tenancy.admin_domains` / `APP_ADMIN_DOMAINS`, apex redirect, Financiero host | earlier commits on this branch |
| 2 Data layer | Done: central migration, `app/Site/Models`, factories, `site:import-legacy` | `d9557374` |
| 3 Frontend foundation | Done (scope below) | `4879ee7c`, `8fb72516` |
| 4 Site + SSR | Done: Site subapp on admin domains, SSR for the Site only, ported tests (scope below) | see `git log` after `5abe3fb` |
| R Restack | Done 2026-12-06; visual suite verified 2026-12-07 (`ams.spec.ts` 255/255 on three viewports, `site.spec.ts` 24/24, 24 AMS baselines refreshed in `805743b7`; `ideal10.spec.ts` not run): rebased onto the implemented entity-portals; `entities` unified, Site models aliased, importer merges by slug, Welcome deleted, specs use `/office` | `git log --grep` "merge the site directory entities", "follow the Office rename", "delete the unrouted Welcome" |
| R2 Restack on tenant-settings | Done 2026-12-10 (local, not pushed): rebased onto the implemented tenant-settings (incl. its 2026-12-10 changes); the wizard keeps only the subdomain, `VisualSeeder` seeds `entity_settings`; then the 2026-12-10 user decisions (see "2026-12-10 decisions" below). `tests/Site` and `tests/Admin` green (after "fix(site): end tenancy before rendering the Site 404 page"); visual suite run, Admin tenant baselines refreshed, Office document-settings/persuasive-invoice/administration diffs from lower branches await the user (handoff note) | `git log --grep` "ask the creation wizard only", "letterhead into its entity settings", "one subdomain", "Site directory lists", "only when they run Financiero", "links from the subdomain" |
| 5 New Admin panel | Done 2026-12-11 (scope and deviations in "Phase 5 outcome" below): Admin rewritten on ideal-10.com `e5b6208`, roles matrix on the `admin` guard, contact messages, data policy, merged entity directory/form, AMS pages re-homed; `tests/Admin/Feature` green except the known order-dependent `AdminDomainsTest` apex case, `tests/Admin/Unit` and `tests/Site` green; `admin.spec.ts` matches the `ideal10-*` baselines except the listed diffs | `git log f2ca69d..` on this branch |
| 6 Office/Counter to Tailwind | Counter done 2026-12-21 behind `counter-restyle` (both designs kept); Office started 2026-12-12: `tw:`-prefixed Office Tailwind entry, Office Tailwind modal, property picker restyled; Office non-field errors flashed for the layout toast (session notes and stale Office baselines in the handoff) | `git log --grep` "flash non-field errors", "tw:-prefixed Tailwind entry", "restyle the property picker", "missing interest rate error" |
| R3 Restack on pdf-document-restyle, land dark | Done 2026-12-21: rebased onto `feature/pdf-document-restyle` (`c9e5d00c`, which brings admin-command-runner and the dark tenant-settings); the Admin edits the tenant's business data from the entity until `tenant-settings`; the command runner moved into the Admin shell; the Site is dark until `APP_SITE_DOMAINS` (main's welcome page kept); Counter fully converted behind `counter-restyle`. Details in the handoff | `git log --grep` "until tenant-settings", "command runner into the IDEAL.10", "keep the Site dark", "behind counter-restyle" |
| Operator tools | Done 2026-12-22 (local): Entidades → Tenants, Sistema → Funcionalidades (tenant × feature matrix), `TenantFeatureSwitcher` shared with `tenants:feature`, the command runner's CodeMirror script editor and per-line script output. Details in the handoff | `git log --grep` "TenantFeatureSwitcher", "tenants list", "feature matrix", "script editor" |
| 7 | Not started | |
| 8 Help and publications | Done 2026-12-26 (local): what ideal-10.com gained up to `58968e1` (see "2026-12-26" in the handoff). The help and the general publications of Financiero, in the Admin and through the bridge, with a Financiero companion of the same name | `git log --grep` "help and", "editor image handling" |

Deviations from the plan as originally written:
- Phase 2: models are in `app/Site/Models` (log name `site_content`); route/icon-dependent helpers (`publicData`, `publicHref`) were left out and belong in Phase 4. `admin_users` only gained `locale` (no email column). The importer reads the legacy SQLite file via `--source-db`, keeps row ids, rewrites `/storage/componentes/` to `/storage/product-modules/`. Old `audit_logs` are not imported.
- Phase 3: Inertia was already v3 in AMS (nothing to upgrade). Ziggy is fully removed (only three live `route()` calls existed; dead `pages_`/`components_` folders under `resources/js/{private,public}` still hold old `route()` calls and are unreferenced, delete them in Phase 6 with approval). Tailwind 4 installed (exact pins); `resources/css/site.css` is the Site entry, `resources/css/ideal10/components.css` holds the shared design system and `ideal10/admin-shell.css` the admin shell (to be imported by the Admin entry in Phase 5). Admin-only i18n (`lang/es.json`, `en.json`, `SetUserLocale`) is deferred to Phase 5. Bootstrap entries are unchanged (visual suite still green on desktop).
- Phase 4: routes in `routes/site/web.php` (names `site.*`, Spanish URLs) under middleware group `site.web`, registered per admin domain; Admin's `/` Welcome route is retired (`WelcomeController`/`Welcome.vue` are dead files, drop in Phase 5) and admin logout now goes to `admin.login`. SSR is scoped by `App\Site\Support\SiteSsrGateway` (a request attribute set by the Site Inertia middleware; it also forgets the scoped `SsrState`), bundle `bootstrap/ssr/ssr.js` from `resources/js/ssr.ts`; Site pages use the default `app` element id (v3 SSR options forbid `id`). Unknown URLs on admin domains render the Site `Error` page (Inertia requests get a 409 location, JSON keeps the default). All Site links use Wayfinder (which bakes the domain in: `//host/path`). The interest-link download now also requires the link to be active. `SiteHealth`, `VisitStats` (dashboard-only) and the product-module image prune command are deferred to Phase 5; `SiteVisit` pruning is scheduled daily. Visual parity spec `tests/Visual/site.spec.ts` + `VisualSiteSeeder` exist but the comparison run against the `ideal10/site/*` baselines has not been executed yet.
- Phase 0: baselines are committed in `tests/Visual/__screenshots__` (24 MB, plain git; revisit Git LFS if they grow). See `docs/testing-and-verification.md` > Visual Regression.

## Order and stacking (2026-12-05)

This branch is third in a four-branch stack: `main` → `feature/entity-portals` → `feature/tenant-settings` → **`feature/ideal10-site-merge`** → `feature/ideal10-oauth-sso`. Since 2026-12-10 it sits on the implemented tenant-settings. The roadmap, the unified entity model and the stacking rules are in `docs/plans/ideal10-ecosystem.md`. Read it before changing anything about entities, tenants or Admin.

What that means here:
- **Entities are unified.** ideal-10.com's entities and entity directory merge with AMS tenants and the Office/Counter portals into the central `entities` table that entity-portals creates. This branch no longer creates its own `entities` table and no longer treats the directory as unrelated to tenants.
- **Settings moved by tenant-settings are out of this plan.** The tenant identity and business fields (`entity`, `department`, `slogan`, `address`, NIT, `email`, `website`, `phone_number`, `bank_account`, `payroll_operator`, persuasive-invoice template) become tenant `entity_settings` edited in Office, and electronic payment settings become tenant-scoped. The new Admin shows neither as tenant form fields.
- **Names follow entity-portals.** `Private` → `Office`, `Public` → `Counter`, `app/Admin` flattened into `app/` (`App\Models\AdminUser`, `app/Http/Controllers`, …), stable morph aliases. Phases 5-7 below use those names; Phases 0-4 were implemented with the old ones and are renamed in the restack.
- **Lands after tenant-settings** as its own release. oauth-sso stacks on this branch.

### Restack reconciliation (when entity-portals and tenant-settings are implemented)
Done on 2026-12-06 (see the status table). How it landed:
- The content migration moved to `2026_12_06_080000_create_site_content_tables` so it runs after entity-portals' `entities`; `entity_links` dropped its `logo` column (sub-entities are child entities now, with their own `branding.logo`). `App\Enums\EntityLinkKind` holds the kinds.
- `App\Models\Entity` gained `client()`, `links()`, `logo_url` and `initials`. Its slug comes from the entity forms; the Site model's slug auto-generation was dropped with it.
- The importer marked `*.ideal-10.com` links as `financiero` and other links as `website` (superseded on 2026-12-10, see below). A sub-entity whose slug is taken by an entity under another parent gets the parent slug as a prefix; if that is taken too, it is reported and skipped.
- `VisualSeeder` now provisions the visual tenant's entity. The visual surfaces keep their `private`/`public` names so baselines did not move. The visual suite was run on 2026-12-07 and matches (see the status table).

### Restack on the implemented tenant-settings (2026-12-10)
- `git rebase --onto <tenant-settings tip> <old plan-only tip>`. Only `AppServiceProvider` conflicted (imports and morph aliases; resolved on tenant-settings' import order, not re-sorted).
- The entity wizard's new-tenant step lost the business fields (legal name, department, NIT, slogan, address, email, website, phone); the tenant pipeline's `SeedEntitySettings` seeds `entity_settings` with the entity name as legal name, and business fields sent to the wizard are ignored (like the Admin tenant form). Its texts point to Office → Datos de la entidad for the document data, logo and signature.
- `VisualSeeder` no longer writes the moved `tenants` columns: it writes the letterhead values into `entity_settings` inside `$tenant->run()`, drawing the same faker values in the same order and keeping the settings row out of the creation clock ticks, so seeded data, ULIDs and timestamps do not shift. `VisualSiteSeeder` and `site:import-legacy` never wrote them.
- Nothing in this branch's Site or Admin code read the `tenant` shared prop, `useTenant` or the central `ElectronicPaymentSetting`, so no other follow-up was needed.

### 2026-12-10 decisions (user)
1. **One `entities.subdomain`** (nullable, unique DNS label, added in place in the site-content migration). It names both the entity's Financiero deployment and its AMS host. With a tenant it must be one of the tenant's domain labels (a blank one is taken from the tenant); the wizard's new-tenant subdomain is the entity subdomain. The migration backfills entities with a tenant from the tenant's first domain, and `Tenant::provisionEntity()` does the same for tenants created in Admin.
2. **Links are built, not stored.** `Entity::financieroUrl()` = `{FINANCIERO_APP_SCHEME}://{subdomain}.{FINANCIERO_APP_HOST}` (+ a non-default `FINANCIERO_APP_PORT`); `counterUrl()` (`/`) and `officeUrl()` (`/office`) use the subdomain on the first `tenancy.subdomain_tenancy_domains` entry (or the tenant's own domain) with `APP_URL`'s scheme and port, and are null when the portal is not served. `EntityLinkKind` is now `website|other`; `entity_links` holds other systems only. The Admin entity edit page shows the built links (no Site page lists entities yet).
3. **`entities.is_listed`** (default false; imported ideal-10 entities get true). `Entity::listed()` = active and listed; the Site directory (Phase 5) uses it. Editable in the entity form and the wizard.
4. **Importer.** Legacy top-level entities have no link, so they still match by slug. A sub-entity whose link is a `*.ideal-10.com` host is an organization with its own Financiero: a child entity with that subdomain (matched by subdomain first, then by slug under the same parent; an existing entity without a parent is moved under it), with no stored link. Any other sub-entity link becomes a `website` (or `other`, for non-HTTP links) product link of the parent. Ambiguous rows (links on `ideal-10.com` itself, nested hosts, a subdomain or slug match elsewhere in the tree or with another subdomain) are reported and skipped; entities created because nothing matched are reported. A second run changes nothing.
5. Admin redesign: no "Desvincular AMS" action; logo only (colour pickers deferred; the current Bootstrap form keeps its colour text inputs until Phase 5 replaces it); directory buttons "Pagos y consultas" (Counter) and "Acceso funcionarios" (Office); `clients` stay separate.

Original steps:
1. **Rebase.** `git rebase --onto <new tenant-settings tip> <old tenant-settings tip>`. Expect conflicts in:
   - `bootstrap/app.php` (renamed route groups next to the `admin_domains` / `site.web` registration);
   - `app/Admin/**` edits (`AuthenticatedSessionController`, `FinancieroBridgeController`, `AdminUser`), which move to the flattened paths;
   - `HandleInertiaRequests*`, plus the `tests/Private` / `tests/Public` additions (now `tests/Office` / `tests/Counter`).
2. **Content migration.** `2026_12_04_000000_create_site_content_tables` is not on `main`, so edit it in place:
   - stop creating `entities`;
   - add `entities.client_id` (nullable FK to `clients`);
   - recreate `entity_links` as product links (`entity_id` FK to the entity-portals `entities`, `kind` such as `financiero|website|other`, `name`, `href`, `client_id`, `order`).
   - Logos use `entities.branding.logo`.
3. **Models.** Drop `App\Site\Models\Entity`; `EntityLink` and `Client` relate to `App\Models\Entity`. Register morph aliases for every Site model.
4. **Importer** (`site:import-legacy`):
   - match ideal-10 entities to existing entities by `slug`, or create directory-only entities (no tenant);
   - turn sub-entities into child entities (`parent_id`), with their `href` stored as a product link;
   - report ambiguous rows instead of guessing (see open questions in the roadmap).
5. **Welcome directory.** It is now entity-backed (entity-portals). Phase 4 already retired its route, so keep deleting it here.
6. **Visual suite.** The AMS baselines cover `/private/*` URLs, which entity-portals moves to `/office/*`. Update the spec paths (not the images), then re-run the full visual suite and `tests/Site` + `tests/Admin`.

## Context

`../ideal-10.com` is a small Laravel 12 / Inertia v2 / Vue 3 / Tailwind 4 app: a server-rendered (SSR) marketing site for IDEAL.10 plus a CMS-style admin (services, clients, entities + sub-entities, product modules "componentes" with Markdown, interest links with file uploads, support phones, users, audit log, site-visit dashboard, es/en admin locale). AMS's current central Admin is a thin panel (tenants CRUD, electronic-payment settings, Financiero bridge, a stub dashboard, and a `Welcome.vue` tenant directory at `/`).

Goal: one codebase, one deploy.
- `ideal-10.com` (apex) serves the marketing site at `/` and the new Admin at `/admin`.
- `*.webams.co` serves each entity's Office and Counter portals (renamed from Private/Public by entity-portals; behaviour unchanged here).
- The new Admin replaces the old shell/dashboard. The entity CRUD (from entity-portals, including tenant, domains, portals and modules), the tenant-scoped electronic-payment settings (from tenant-settings) and the Financiero bridge are re-homed inside it, with no functionality lost.
- AMS frontend moves from Bootstrap/SCSS to **Tailwind 4**, guarded by **pixel-comparison tests** so existing pages do not change visually. ideal-10 code is upgraded to Inertia v3, and Ziggy is replaced by Wayfinder.
- Users: ideal-10 users are merged into `admin_users`.

### Decisions taken (from the user)
1. Merge AMS admin features into the new panel (not drop, not two panels).
2. Rewrite AMS frontend in Tailwind with pixel regression tests; Inertia v3; Wayfinder instead of Ziggy.
3. Two central domains: `ideal-10.com` (apex) and `webams.co` (tenant base domain) — config support already merged to `main`.
4. Central DB tables; unify on `AdminUser`.

### Assumptions to confirm at approval (flagged, cheap to change)
- "Rewrite AMS with Tailwind" = **all three AMS subapps (Admin, Private, Public)** drop Bootstrap; this is the largest piece and is isolated in its own phase.
- New **fourth surface `Site`** (`app/Site`, `routes/site`, `resources/js/site`) for the marketing pages. CLAUDE.md forbids new base folders without approval; Site isn't citizen-facing (Public) nor tenant staff, so it gets its own namespace. `docs/architecture.md` and `docs/naming-and-language.md` get updated.
- `webams.co` apex (no subdomain) 301-redirects to `https://ideal-10.com`.
- The central `Welcome` directory (`Welcome.vue` + `WelcomeController`, entity-backed since entity-portals) is replaced, not kept: public `/` is the marketing home, and the directory becomes a Site page (`/entidades`, active entities with their Office/Counter and product links) plus ideal-10's read-only Admin directory. Both read the unified `entities` table (superseded 2026-12-05: the directory is no longer "unrelated to tenants").
- New code uses English names: `Componente` → `ProductModule` (`product_modules`), `Cliente`/`Client` → `Client`, `InterestLink`, `SupportPhone`, `Service`, `Entity`/`EntityLink`, `SiteVisit`. **Public URLs stay Spanish** (`/nosotros`, `/contacto`, `/ideal-10`, `/enlaces_de_interes`, `/componentes/{slug}`) for SEO/link continuity.

### ideal-10.com source state (re-read at `e5b6208`, 2026-12-11)
Phase 5 ports from `e5b6208` (2026-12-09, 25 commits after `e49be02`); the `ideal10-*` baselines were recaptured at it. What those commits added (admin unless noted):
- **Roles and permissions** (spatie, guard `web` upstream): sections come from `AdminNavigation` items with a `permission` key, names `{section}.{action}` (actions view/create/update/delete/password/publish/notify); "Super admin" passes every gate; roles matrix (`Roles/Index`, `Roles/Form`) with no-escalation rules; one role per user; `auth.can` shared prop and a `can()` plugin hide controls; 403 on Inertia becomes a flash; `app:sync-permissions` runs on deploy.
- **Temporary passwords:** new users get a generated password (no password field), optionally mailed; `must_change_password` blocks every non-GET admin request until replaced (`RequirePasswordChange`, a modal that cannot be dismissed); admins can reset a user's temporary password.
- **Username identity:** password reset and confirmation by username (mail goes to the user's optional email); only a Super admin can change their own username.
- **Contact messages:** the public form stores messages (spam filter with an encrypted form token, `throttle:contact`), mails users holding `contact-messages.notify`; admin list/show with unread badge; deletion audited without personal data.
- **Data policy:** versioned `privacy_policy_versions` (immutable once published, withdrawable once), draft edited in a Tiptap WYSIWYG Markdown editor, publish/withdraw confirmed by an emailed 6-digit code; public page `/politica-de-tratamiento-de-datos` (Site), consent checkbox on the contact form, which closes when no policy is in force.
- **Entities:** the separate entities index is gone; the directory is the index, with New/Edit/Delete in its side panel.
- **Audit:** long texts kept whole and diffed (`TextDiff`), policy text diff on `published`, role permission changes logged.
- **Branded mail** layout for all of the above.

Earlier state, re-read at `e49be02` (2026-12-03), still applies: Notable state: frontend already Inertia v2 + Vue SSR (public) with two Vite entries/blade roots (`admin.js`/`admin.blade.php`, `public.js`/`public.blade.php`, `ssr.js`); Blade/Alpine/Flowbite removed; pages live in `resources/js/Pages/{Admin,Auth,Profile,Public}`; newest changes:
- Navbar (`Components/Public/Navbar.vue`): `Contáctanos` is now a regular menu link (`/contacto`, active on `contacto`); the green header button is **"Acceso al sistema"** → sign-in, a plain `<a rel="nofollow">` full page load (sign-in lives in the other bundle), with a phone-only twin at the end of the collapsible menu; the user icon (`UserIcon`) is gone. In AMS the button targets the Admin login (`/admin/login`, Wayfinder URL, still a full page load since Site and Admin are separate Vite entries); update `NavbarTest` equivalents accordingly.
- `Layouts/GuestLayout.vue`: rounded (`rounded-3xl`) white card with the logo inside, `bg-gray-100`; used by Login/Forgot/Reset/Verify/Confirm → becomes the Admin guest layout (Admin login restyles to it; Phase 0 baseline for admin login must come from this version, not AMS's old login).
- Also recent: cookieless site-visit stats + dashboard site-status card, directory search/side panel fixes, mobile-friendly admin menu, WhatsApp float + link previews (SEO), code-drawn Ideal10 screen, mint-and-white contact block, recoloured process map. All covered by the existing port list; Phase 0 baselines of ideal-10 must be captured at this commit.
- Tests to port now include `Pages/NavbarTest`, `InertiaSurfaceTest` (reshaped for AMS per-subapp middleware), `UserLocaleTest`, `SpanishTranslationsTest`.

## Phase 0 – Safety net first (before any change)

0. **Isolate the work**: create a dedicated branch (`feat/ideal10-site-merge`, cut from `main`) in a separate git worktree (via EnterWorktree, e.g. `../ams-ideal10-merge`) and do all phases there; `main` and the current checkout (which has an unrelated modified `financiero` submodule pointer) stay untouched. Each phase lands as focused, atomic commits on that branch (conventional commits per commitlint, no attribution trailers); PRs to `main` per phase as listed under delivery order. The worktree needs its own `.env`, `vendor`/`node_modules` install and Sail ports/volumes so it does not clash with the main checkout's containers.

1. Add Playwright visual-regression harness (new dev dep, approved via this plan): `tests/Visual/` + `playwright.config.ts`, deterministic setup (fixed viewport set 1440/768/390, frozen time, animations off, fonts self-hosted/pinned, seeded data via factories, `toHaveScreenshot` with small `maxDiffPixelRatio`). Runs in a pinned Playwright container so CI == local. Not part of the default PHPUnit run; separate `just visual` recipe and CI job.
2. Capture **baselines of the current Bootstrap AMS** for every Admin, Private and Public page (login, dashboard, tenants, property search/assessment tables, invoices, etc.; list generated from `routes/*/web.php`). Commit baselines.
3. Capture baselines of **ideal-10.com's current pages** (all public pages, admin pages, login) from its running app with representative data (export a DB snapshot / seed fixture). These are the targets the ported site/admin must match.

## Phase 1 – Domains and routing (`bootstrap/app.php`, `config/tenancy.php`, `config/session.php`, `config/sanctum.php`, `config/cors.php`)

- **Already on `main` (commit 02011816, now in this branch):** `APP_DOMAIN` is a comma-separated list parsed into `tenancy.central_domains`; `APP_SUBDOMAIN_TENANCY_DOMAINS` → `tenancy.subdomain_tenancy_domains` (null = all) selects which central domains resolve tenants; `App\Http\Middleware\InitializeTenancyByAllowedSubdomain` replaces stancl's middleware in the `tenancy` group; `PreventAccessFromCentralDomains` blocks tenant routes on every central domain; covered by `tests/Private/Feature/MultipleCentralDomainsTest`. No work needed here. Production env: `APP_DOMAIN=ideal-10.com,webams.co`, `APP_SUBDOMAIN_TENANCY_DOMAINS=webams.co`.
- **Remaining gap:** `bootstrap/app.php` (`->using` closure, ~line 108) still loops Admin routes over *every* central domain, so Admin would also be served on `webams.co`. Add `tenancy.admin_domains` (env `APP_ADMIN_DOMAINS`, comma-separated, default = all central domains so current behaviour/tests are unchanged; production `ideal-10.com`). Admin **and the new Site routes** register only on `admin_domains`. Central domains not in `admin_domains` (the `webams.co` apex) get a route redirecting to the first admin domain. Document the variable in `.env.example` and `docs/deployment.md`, and extend `MultipleCentralDomainsTest` / `AdminRoutingTest` (admin 404 on `webams.co`, redirect on apex).
- Tenant URL helpers: `FinancieroBridgeController` (`defaultHost` = first central domain) and any `tenant_route`/`SetTenantDefaultParameter`/Wayfinder-baked host must use the first `subdomain_tenancy_domains` entry, not `central_domains[0]` (which becomes `ideal-10.com`). `tests/TenantTestCase` builds `testing.<central_domains[0]>`; keep working by default (tests don't set admin/tenancy env) or point it at the tenancy domain. Wayfinder bakes hosts at build time (`app-node.sh` runs `wayfinder:generate`), so verify generated URLs per domain.
- Sessions: cookie domain must not be shared across `ideal-10.com` and `*.webams.co` (separate registrable domains, so already isolated); confirm `SESSION_DOMAIN` unset. Update CORS pattern (`^https?://.*\.ams.ideal-10\.com$` → `*.webams.co`), Sanctum stateful domains, trusted proxies, `.env.example`, `docs/deployment.md`.
- Route names: Site under `site.*`; Admin remains `admin.*`. ideal-10's Breeze `/login`, `/dashboard`, `/profile` map to `/admin/login`, `/admin`, `/admin/profile`. Add redirects only where old URLs were public/SEO-relevant. `/up` unchanged.
- `PublicRoutingTest`/`PrivateRoutingTest` already updated upstream; only Admin/Site host tests remain.

## Phase 2 – Data layer (new incremental central migrations; never edit the baseline)

- New migration(s) in `database/migrations` for central tables: `services`, `clients`, `entities`, `entity_links`, `product_modules`, `interest_links`, `support_phones`, `site_visits`. Collapse ideal-10's 16 migrations into the final schema (ignore dropped columns: `nav_items`, `entities.public`, icon/description on links). No name collisions with existing central tables.
- `admin_users`: add `locale` (es/en, default es) and make `email` optional/nullable if absent; `username` already exists. Add Profile + password-reset flow (ideal-10 has forgot/reset password; AMS admin has none) only if mail is configured centrally. Otherwise keep admin-created passwords. Decide at implementation, default: port reset flow, off until mail set.
- Auditing: drop ideal-10's custom `audit_logs`/`Auditable`/`Audit`; use AMS's existing `App\Models\Concerns\AuditsChanges` (spatie activitylog, central `activity_log`) on all new models, and log login/logout/login_failed as activities. Admin "Auditoría" page reads from `Activity`.
- (Implemented with its own `entities` table; reworked by the restack reconciliation above to extend the entity-portals `entities` instead.)
- Models under `app/Site/Models` (content) and the flattened `app/Models` as appropriate, with factories + seeders (CLAUDE.md requires them), FormRequests ported 1:1 (validation rules incl. Colombian phone regex, upload limits, 200 MB file uploads – check PHP/Caddy limits).
- Storage: files on the `public` disk under the same folder names (`clients/`, `entities/`, `componentes`→`product-modules/`, interest-link files); reuse AMS filesystem config. Move static legacy files in `public/assets/**` into `public/`.
- **One-off importer** `artisan site:import-legacy {--source-db=} {--source-storage=}`: copies content tables (mapping `componentes`→`product_modules`, remapping image paths), merges users into `admin_users` (keep bcrypt hashes; username collisions reported, not overwritten), copies uploaded files. Dry-run mode and a row-count report. Optionally import old `audit_logs` into `activity_log` (skip by default).

## Phase 3 – Frontend foundation in AMS

1. Tailwind 4 into AMS Vite (`@tailwindcss/vite`, `@tailwindcss/typography`); per-surface CSS entries (`resources/css/{admin,private,public,site}.css`) with a shared token layer. Remove Bootstrap, Bootstrap Icons, Sass and scss files at the end of Phase 6 (not before baselines pass).
2. Inertia: ideal-10 code ported to Inertia v3 (`@inertiajs/vue3` v3; axios not used; event renames per the v3 notes in CLAUDE.md), TypeScript (`<script setup lang="ts">`), Wayfinder `@/actions` / `@/routes` imports replacing Ziggy `route()` (and ideal-10's `lib/route.js`, `config/ziggy.php` two-group trick). Also remove Ziggy from AMS entries (ZiggyVue is still in `admin.ts`/`public.ts`).
3. Reuse, don't duplicate: AMS `HandleInertiaRequestsBase`, flash-prefix pattern, `Shared` frontend utilities; ideal-10's `InertiaSurface` (surface-by-middleware) is replaced by AMS's per-subapp middleware + root views.
4. Port ideal-10's i18n (`lang/es.json`, `en.json`, `SetUserLocale`) for the Admin surface only; merge with AMS `lang/`.

## Phase 4 – Site (marketing) subapp + SSR

- `app/Site/Http/Controllers` (Page, ProductModule, InterestLink, Contact, Whatsapp), `routes/site/web.php`, middleware group `site.web` (`web` + Site Inertia middleware, **no tenancy**), `resources/views/site.blade.php`, `resources/js/site.ts`, pages under `resources/js/site/pages` (Home, Nosotros, Contacto, Ideal10, EnlacesDeInteres, ProductModules/Show, Error), components (Navbar, Footer, Seo, ServiceCard, ClientLogo/Ticker, IntegrationDiagram, ProductMockup, WhatsappFloat, CatalogIcon). Port `PublicLayout`, `app.css` design tokens (emerald/slate), Lucide icon build (`resources/icons/`), Markdown rendering (`ProductModule::renderMarkdown`), `VisitTracker`/`RecordPageView` (`track.visit`), `SiteHealth`, `VisitStats`, `IntegrationDiagram`, `Icons` support classes → `app/Site/Support` or `app/Admin/Support` by owner.
- 404 for the central host renders Site `Error` page (AMS exception renderer already namespaces by route prefix; add `site`).
- Contact form: today it only validates and flashes (TODO upstream) and `.env` has a stale `WEB3FORMS_KEY`. Port as-is; flag as follow-up, don't invent delivery.
- SSR: AMS has none (Inertia SSR default-on in `config/inertia.php` but no bundle). Add `resources/js/ssr.ts` for Site only (Inertia v3 `@inertiajs/vite` simplified SSR), `vite build --ssr`, `INERTIA_SSR_*` env, and set SSR disabled for Admin/Private/Public so those requests don't attempt it. Keep ideal-10's graceful fallback (`PublicSsrGateway`).
- Pixel tests: Site pages must match Phase 0 ideal-10 baselines.

## Phase 5 – New Admin panel (replace old shell, keep AMS functions)

Replanned 2026-12-11: the target is ideal-10.com at `e5b6208` (see "source state"), including everything those commits added. The admin UI is ported as is (views, components, `ideal10/components.css` + `ideal10/admin-shell.css`), from JS + Ziggy to TypeScript + Wayfinder on Inertia v3, and measured against the recaptured `ideal10-admin-*`/`ideal10-auth-*` baselines.

Decisions (user, 2026-12-11):
- Port **all** of `e5b6208`, admin and Site parts.
- `admin_users` gains a nullable unique **`email`** (with `must_change_password` and the missing `last_login_at`); mail features work when it is set.
- **Authorization:** the roles matrix on the `admin` guard, with central spatie tables (same names as the tenant ones; the default connection and the permission cache key already follow the tenancy context). Sections are ideal-10's plus AMS's own: entities (including tenant, domains, portals and modules), entity levels, electronic payment settings, Financiero bridge, monitoring (Telescope/Pulse). Existing admins become Super admin. This replaces "any admin = full access".

Scope:
- Adopt ideal-10 `AdminLayout` (sidebar with badges, responsive drawer, user menu, password modals), `GuestLayout`, `AdminNavigation` as the single source for sidebar, dashboard and permission sections, the Dashboard (section counts, recent changes from `Activity`, `SiteHealth`, `VisitStats`, directory search, filtered by permission), shared Admin components (Modal, DeleteModal, IconPicker, Tiptap MarkdownEditor, ReorderArrows, PageHeader, Flash, TextDiff, ConfirmWithCode…), `ReordersRecords`, admin i18n (`lang/{es,en}.json`, `SetUserLocale`).
- Admin pages: Services, Clients, Product modules, Interest links, Support phones, Users (= `AdminUser`), Roles, Audit log (reads `Activity`), Contact messages, Data policy, Profile; auth pages (login by username, forgot/reset by username, confirm password, forced password change).
- **Entities (one page set, not two).** Following upstream, the entity directory is the index (side panel with New/Edit/Delete). The form merges ideal-10's Entities form (name, slug, logo, client, sub-entity link rows) with the entity-portals entity CRUD:
  - **Directory:** name, slug, subdomain, level, parent, logo (no colour pickers; decided 2026-12-10), client, `is_listed`.
  - **Products:** the `entity_links` rows, for other systems only (website, other). Financiero, Counter and Office links are built from the subdomain (`financieroUrl()`, `counterUrl()`, `officeUrl()`) and shown read-only.
  - **AMS:** attach or create a tenant, its domains, the Office/Counter toggles and the Pennant modules. With a tenant, the subdomain is the tenant's, and editing the tenant's domains re-syncs it. No "Desvincular AMS" action (decided 2026-12-10).
  - **Integrations side panel:** payment and Financiero-bridge status, linking to those pages.
  - The creation wizard keeps its steps in the new styling. There is no separate Tenants nav item, and no business fields: legal name, NIT, contact and bank details are edited by entity staff in Office (tenant-settings).
- **Site directory page** (`/entidades`): `Entity::listed()` (active and `is_listed`), each with buttons "Pagos y consultas" (Counter) and "Acceso funcionarios" (Office), plus its Financiero and product links, all built as above.
- **Site side of `e5b6208`:** contact messages stored with consent and policy version, spam filter and limiter, policy page, footer link, print styles.
- **Re-home** the remaining AMS admin features into the new layout: entity levels, electronic payment settings (the tenant-scoped controller from tenant-settings, index aggregated across tenants) and the Financiero bridge (tokens stay in central `tenants.data`). Keep their controllers, requests and tests; layout, styles and permission middleware change.
- Auth: single `admin` guard/`AdminUser` (username login). Replace ideal-10's `auth`/`web` guard with `auth:admin`/`admin` everywhere (permissions, roles, audit listeners, password broker). `AdminSeeder`/`CreateAdminUser` unified with ideal-10's `app:create-admin-user` (username, optional email, Super admin).
- `site:import-legacy` also imports Financiero's help modules, articles and general publications (since 2026-12-26; `/storage/ayuda/` → `/storage/help-articles/`, `/storage/publicaciones/` → `/storage/publications/`), but not the site's API tokens.
- `site:import-legacy` also imports roles (remapped to guard `admin`), user roles, `email`/`must_change_password`, contact messages and policy versions (legal records, ids kept).
- Admin drops Bootstrap: `resources/css/admin.css` (Tailwind) replaces `admin.scss`, and Admin stops using the Bootstrap-based `resources/js/shared/components`. New npm dependency: Tiptap (`@tiptap/{vue-3,starter-kit,pm,markdown,extension-image}`).
- Old AMS `admin-*` visual entries are retired; a new `admin.spec.ts` compares AMS's Admin with the `ideal10-admin-*`/`ideal10-auth-*` baselines, and AMS-only pages get their own baselines once reviewed.

### Phase 5 outcome (2026-12-11)
Landed as planned, with these deviations (approved by the user on 2026-12-11):
- **Tenants:** no Tenants pages or nav item; the tenant is edited from the entity form. Tenants can no longer be deleted from the Admin. Saving a tenant replaces its domain list (at least one; a domain that belongs to another tenant is rejected instead of taken over; removed domains are deleted) and re-syncs the entity subdomain (`Entity::syncSubdomainWithTenant()`). Once attached, a tenant cannot be changed or detached; an entity without one can create it from the edit form.
- **Site `/entidades`** (`site.entities.index`) has no navbar or footer link (adding one would change every Site page against the ideal-10 baselines). Its visual baseline shows no portal buttons, because the demo tenant's entity is not listed.
- **Wording:** the entity form says "enlaces" where ideal-10 says "subentidades" (AMS sub-entities are child entities), and offers 5 quick-add link suggestions instead of 11.
- **Roles:** role pivot changes are logged as one `updated` activity with the old and new permissions in `properties` (no `Audit::addChanges`).
- **Auth:** login errors show on the username field; logout goes to `admin.login`. Rate limiters (`contact`, `policy-code`, `policy-publish`) live in `RouteServiceProvider`.
- **Visual:** `VisualSeeder` empties `activity_log` and names the admin "Administrador" so the dashboard and audit pages match. Remaining parity diffs: dashboard (the demo tenant's entity and visit figures), roles create/edit (AMS-only permission rows), entity directory/edit (wording and suggestions above), entity create (the AMS 7-step wizard, by design). AMS-only pages have their own baselines (`admin-entity-levels`, `admin-electronic-payment-settings-{index,create}`, `admin-financiero-bridge`, `site-entities`); the wizard steps and the payment-setting edit page have none yet. The old `admin-*` baselines were removed.
- **History:** the commits are split by topic and not every one builds or passes on its own; the branch tip does.
- `WelcomeController`/`Welcome.vue`, `layouts/Default.vue`, `types/DirectoryEntry.ts`, `admin.scss` and the unused admin button components are deleted.

## Phase 6 – Convert AMS Office + Counter (formerly Private + Public, and existing admin pages) from Bootstrap to Tailwind

- Per-surface, per-page loop: rewrite templates with Tailwind utilities/component classes, run visual tests against the Phase 0 baselines, fix until within threshold, commit. Order: Admin (already in new shell) → Counter → Office (largest: property search/assessment tables; follow memory notes on Private design scope: white background, denser spacing, don't touch ActionButtons).
- Shared primitives first (buttons, forms, tables, modals, alerts, badges, grid/spacing) as Tailwind `@layer components` so pages convert mechanically. Replace Bootstrap JS behaviours (modals, dropdowns, tooltips, collapse) with Vue implementations (ideal-10 `Modal`/`Dropdown` are reusable).
- Office: done with the Ideal 10 stylebook (`@ideal10/stylebook`) in entity-portals; every later branch adds its Office screens on it, without Bootstrap or a `tw:` prefix (see `docs/frontend-guide.md`).
- Counter, 2026-12-21: converted whole, not per page, because it is small (8 pages). Both designs are kept and chosen per request by the `counter-restyle` tenant feature (land dark): `counter-tailwind.blade.php` + `counter-tailwind.ts` + `counter-tailwind.css` (`tw:` prefix, with preflight since no Bootstrap loads there, `ct-*` component classes, Bootstrap Icons font kept) and `resources/js/counter/tailwind/**`. See `docs/frontend-guide.md` > "Tailwind in Counter". No visual baselines yet for the restyled pages.
- Only after all three surfaces pass: remove `bootstrap`, `bootstrap-icons`, `sass`, scss files; `package.json` cleanup (needs approval already covered by this plan).
- Risk: pixel parity across Bootstrap→Tailwind is time-consuming; agree thresholds (suggest ≤0.1% pixel ratio, per-page overrides documented) and treat intentional differences via explicit baseline updates in the same commit.

## Phase 7 – Build, CI, deploy, cutover

- `docker/deploy`: keep AMS's boot-time `wayfinder:generate` + `npm run build` (add `--ssr`); add an `ssr` program (`php artisan inertia:start-ssr`) to supervisord in the `app` target; node already in image. Dev supervisord + Sail: ssr process for Site.
- CI: `tests.yml` add Vite SSR build; add visual-regression job (Playwright container); keep commitlint.
- Coolify: add `ideal-10.com` (apex) and `*.webams.co` (wildcard) to the same app; DNS + TLS for both; `APP_DOMAIN`, `TENANT_DOMAIN` env.
- Cutover: freeze ideal-10.com content edits → run importer against production DB + copy storage → verify counts/images → switch DNS → keep old app read-only for 1–2 weeks → archive repo. Old `ams.ideal-10.com` / `*.ams.ideal-10.com` hostnames (if in use by existing tenants) need a redirect or dual-domain period: **verify current tenant hostnames in `domains` table before DNS change**.
- Docs: update `docs/architecture.md`, `docs/frontend-guide.md`, `docs/deployment.md`, `docs/project-orientation.md`, `docs/naming-and-language.md`, `docs/testing-and-verification.md`, `CHANGELOG.md`.

## Tests (PHPUnit, per CLAUDE.md; port don't delete)

- Port ideal-10 feature tests to `tests/Site/{Feature,Unit}` and `tests/Admin/Feature` (Services/Clients/Entities/ProductModules/InterestLinks/SupportPhones/Users/AuditLog/Dashboard/Profile/Locale, ComponenteShow, ContactForm, HomeIntegrationDiagram, VisitTracking, SharingAndWhatsapp, SpanishTranslations). Convert any Pest to PHPUnit; drop Breeze tests that don't apply (registration).
- New: domain routing tests (admin only on `ideal-10.com`, tenants only on `*.webams.co`, `webams.co` apex redirect, admin not reachable on `webams.co`), importer tests (mapping, collisions, dry-run), SSR-on-Site-only test (port `RendersWithSsr` concern).
- Visual regression (Playwright) as described.
- Pint on all PHP; run affected tests per phase, ask before the whole suite.

## Verification

1. `vendor/bin/sail artisan test --compact` per phase with filters; full suite at the end (ask first).
2. `vendor/bin/sail npm run build` (client + SSR) and `vue-tsc` clean; `wayfinder:generate` emits `ideal-10.com`/`webams.co` URLs correctly.
3. Local multi-domain check (e.g. `ideal-10.test`, `acme.webams.test` via hosts/dnsmasq): marketing home, admin login → dashboard, all admin CRUD + reorder + uploads, tenant subdomain public and private logins, apex redirect.
4. Visual regression suite green against Phase 0 baselines for all surfaces.
5. Importer dry-run on a copy of production ideal-10.com data; compare counts and spot-check images/files.
6. Staging deploy (main → staging via existing workflow) before tagging production.

## Suggested delivery order / PRs
Phase 0 → 1 → 2 → 3 (Inertia/Wayfinder/Tailwind scaffolding, no visual change) → 4 → restack reconciliation → 5 → 6 (one PR per surface) → 7. Phases 4–5 can ship behind the new domain before Phase 6 completes, since ported ideal-10 pages are already Tailwind (both CSS systems coexist per-surface until Bootstrap is removed).

## Critical files
`bootstrap/app.php`, `config/tenancy.php`, `config/inertia.php`, `vite.config.ts`, `app/Admin/**` (flattened into `app/` by entity-portals), `routes/admin/*`, `resources/js/admin/**`, `resources/views/*.blade.php`, `docker/deploy/**`, `.github/workflows/*`; ideal-10 sources: `routes/{web,admin}.php`, `app/Http/Controllers/**`, `app/Models/**`, `app/Support/**`, `resources/js/{Pages,Components,Layouts,lib}/**`, `resources/css/app.css`, `resources/icons/**`, `database/migrations/**`, `tests/**`.
