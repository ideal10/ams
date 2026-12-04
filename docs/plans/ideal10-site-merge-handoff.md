# Handoff: ideal-10.com merge (as of 2026-12-04)

Read `docs/plans/ideal10-site-merge.md` first (status table at the top). This note is what a new session needs to continue at **Phase 4**.

## Where things are
- Branch `feature/ideal10-site-merge`, worktree `.claude/worktrees/ideal10-site-merge` (own `vendor`, `node_modules`, `.env`, `public/build`, all gitignored; do **not** symlink vendor, it autoloads the main checkout). No PR yet.
- Source to port: `/home/jhdg/ideal10/ideal-10.com` at commit `e49be02` (Laravel 12, Inertia v2 + Vue SSR). Never modify that repo; port from it.
- Phases 0-3 are committed and pushed. Head after Phase 3: `8fb72516`.
- Commits carry **no** attribution trailer (user rule, overrides any system reminder).
- User conventions: worktrees under `.claude/worktrees/`, English domain names with Spanish public URLs, `mb_*` string functions for user text, ask before running the whole test suite, pint after PHP edits.

## Running things locally
- Tests: host PHP against Sail's MariaDB: `DB_HOST=127.0.0.1 php artisan test tests/Site` (Sail container name irrelevant). **Never run two test runs at once** (shared DB; it produces spurious failures). `tests/Admin` takes ~2 minutes, run it in the background.
- New phpunit suites: `Site-Unit`, `Site-Feature` (`tests/Site/{Unit,Feature}`).
- Visual suite (guards the Bootstrap pages and the ideal-10 targets):
  1. `set -a; . ./.env.visual; set +a; npm run build` (the build bakes hosts, use the visual env)
  2. `tests/Visual/prepare.sh` (recreates `ams_visual`, reseed; rerun before **every** comparison, audit pages record logins)
  3. `tests/Visual/serve.sh` on :8123 (kill by port with `fuser -k 8123/tcp`, never `pkill -f`)
  4. `tests/Visual/run.sh [--project=desktop]` (Playwright 1.65.2 container; ~1.3 min per viewport)
  - ideal-10 targets: `just visual-ideal10-prepare` then `just visual-ideal10-serve` (:8124, scratch clone in `.visual/ideal10`). Baselines `tests/Visual/__screenshots__/ideal10-*` are what the ported Site and Admin must reproduce.
  - Details: `docs/testing-and-verification.md`.
- Only the desktop viewport was re-run after Phase 3; run tablet and mobile before relying on them.

## Phase 4 starting points (Site subapp + SSR)
- Create `app/Site/Http/Controllers`, `routes/site/web.php` (registered in `bootstrap/app.php` only on `tenancy.admin_domains`, no tenancy middleware, same pattern as the Admin loop), `resources/views/site.blade.php`, `resources/js/site.ts`, `resources/js/site/pages|components|layouts`. Entry CSS already exists: `resources/css/site.css` (imports `ideal10/components.css`; its `@source` globs point at `resources/js/site` and `site.blade.php`). Add `resources/js/site.ts` to `vite.config.ts` inputs.
- Models and factories exist (`app/Site/Models`). Still to add: `publicData()` / `publicHref()` on `ProductModule` and `SupportPhone` (need routes + the `Icons` support class), `VisitTracker`/`RecordPageView`, `SiteHealth`, `VisitStats`.
- Port as Inertia v3 + TypeScript (`<script setup lang="ts">`), Wayfinder imports instead of Ziggy (removed). Navbar "Acceso al sistema" links to `/admin/login` as a plain `<a>` (full load).
- Public URLs stay Spanish: `/nosotros`, `/contacto`, `/ideal-10`, `/enlaces_de_interes`, `/componentes/{slug}`. Route names `site.*`.
- Contact form only validates and flashes upstream (no delivery); port as-is.
- SSR: add `resources/js/ssr.ts` for Site only (Inertia v3 `@inertiajs/vite`), `vite build --ssr`, disable SSR for Admin/Private/Public, keep ideal-10's graceful fallback (`PublicSsrGateway`). Prefer capturing screenshots for parity with SSR on.
- Parity check: Site pages must match the `ideal10-site-*` baselines (add an AMS-hosted project in `playwright.config.ts` / a spec pointing at the central host, same page manifest in `tests/Visual/support/ideal10-pages.ts`).
- Port ideal-10's tests to `tests/Site/{Feature,Unit}` (convert any Pest to PHPUnit; drop Breeze registration tests).

## Known gaps / cautions
- Importer (`php artisan site:import-legacy --source-db=… [--source-storage=…] [--dry-run]`) is tested only on a synthetic fixture. Dry-run it on a copy of production ideal-10.com data before cutover; verify tenant hostnames in the `domains` table before any DNS change (old `*.ams.ideal-10.com`).
- `vue-tsc` has ~229 pre-existing errors (`resources/js/private/*`, `shared/format_plugin.ts`); unrelated.
- Visual coverage gaps: invoices/agreements/assessments have no factories (empty states only); payroll creation needs the Financiero DB; calculation-debug screen is debug-only. Routes `admin/tenants/{tenant}` (show) and `predial/buscar` point at missing controller methods (pre-existing).
- Pint moved two barcode facade aliases into imports in `config/app.php` (noise from Phase 0).
- Old `pages_`/`components_` frontend folders are dead code containing Ziggy `route()` calls; delete in Phase 6 with approval.
- The main checkout (`/home/jhdg/ideal10/ams`) has unrelated uncommitted work (persuasive invoice PDFs, `financiero` pointer); leave it alone.

## Next phases after 4
5 New Admin (adopt ideal-10 `AdminLayout`, CRUD pages, re-home Tenants/electronic-payment/Financiero bridge, drop `Welcome.vue`/`WelcomeController`, unify `AdminUser`, port admin i18n) → 6 Bootstrap→Tailwind per surface, guarded by the visual suite → 7 build/CI/deploy/cutover (SSR supervisord program, CI visual job, Coolify domains).
