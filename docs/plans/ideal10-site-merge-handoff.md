# Handoff: ideal-10.com merge (as of 2026-12-05)

Read `docs/plans/ideal10-site-merge.md` first (status table at the top). This note is what a new session needs to continue at **Phase 5**.

## Where things are
- Branch `feature/ideal10-site-merge`, worktree `.claude/worktrees/ideal10-site-merge` (own `vendor`, `node_modules`, `.env`, `public/build`, all gitignored; do **not** symlink vendor, it autoloads the main checkout). No PR yet.
- Source to port: `/home/jhdg/ideal10/ideal-10.com` at commit `e49be02` (Laravel 12, Inertia v2 + Vue SSR). Never modify that repo; port from it.
- Phases 0-3 are committed and pushed (head after Phase 3: `8fb72516`, docs `5abe3fb`). Phase 4 is committed on top (see `git log`); push state: check `git status -sb`.
- Commits carry **no** attribution trailer (user rule, overrides any system reminder).
- User conventions: worktrees under `.claude/worktrees/`, English domain names with Spanish public URLs, `mb_*` string functions for user text, ask before running the whole test suite, pint after PHP edits.

## Running things locally
- Tests: host PHP against Sail's MariaDB: `DB_HOST=127.0.0.1 REDIS_HOST=127.0.0.1 php artisan test --compact tests/Site` (without `REDIS_HOST` some Admin tests hang on the `valkey` lookup; run `tests/Admin` per file if the whole directory stalls) (Sail container name irrelevant). **Never run two test runs at once** (shared DB; it produces spurious failures). `tests/Admin` takes ~2 minutes, run it in the background.
- New phpunit suites: `Site-Unit`, `Site-Feature` (`tests/Site/{Unit,Feature}`).
- Visual suite (guards the Bootstrap pages and the ideal-10 targets):
  1. `set -a; . ./.env.visual; set +a; npm run build` (the build bakes hosts, use the visual env)
  2. `tests/Visual/prepare.sh` (recreates `ams_visual`, reseed; rerun before **every** comparison, audit pages record logins)
  3. `tests/Visual/serve.sh` on :8123 (kill by port with `fuser -k 8123/tcp`, never `pkill -f`)
  4. `tests/Visual/run.sh [--project=desktop]` (Playwright 1.65.2 container; ~1.3 min per viewport)
  - ideal-10 targets: `just visual-ideal10-prepare` then `just visual-ideal10-serve` (:8124, scratch clone in `.visual/ideal10`). Baselines `tests/Visual/__screenshots__/ideal10-*` are what the ported Site and Admin must reproduce.
  - Details: `docs/testing-and-verification.md`.
- Only the desktop viewport was re-run after Phase 3; run tablet and mobile before relying on them.

## Building
- `npm run build` = client build + `vite build --ssr` (SSR bundle `bootstrap/ssr/ssr.js`, gitignored). The Site feature tests start that bundle on port 13799 (`tests/Site/Concerns/RendersWithSsr.php`) and skip when it is missing, so rebuild after Site frontend changes.
- If the DB host does not resolve from where you build (host shell vs `mariadb`), the Wayfinder vite plugin and artisan hang: prefix `DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_DRIVER=array`.

## Phase 4 leftovers
- Visual parity of the Site is **not yet run**: `just visual-build`, `just visual-prepare`, `just visual-serve`, then `tests/Visual/run.sh site.spec.ts` (compares with `ideal10/site/*`; the spec skips under `--update-snapshots` so AMS never overwrites the ideal-10 baselines). Fix any diffs before Phase 6 relies on them.
- Production SSR process (`node bootstrap/ssr/ssr.js`, supervisord) is Phase 7; until then the Site falls back to client rendering.

## Phase 5 starting points (new Admin panel)
- Adopt ideal-10 `AdminLayout` and its CRUD pages (services, clients, product modules, interest links, support phones, admin users) under `resources/js/admin`, importing `resources/css/ideal10/admin-shell.css`.
- Port the dashboard pieces left out of Phase 4: `SiteHealth`, `VisitStats` (into `app/Admin/Support` or `app/Site/Support` by owner) and the product-module image prune command; plus their ideal-10 tests (stats/dashboard tests from `VisitTrackingTest` were skipped).
- Re-home Tenants, electronic payment settings and the Financiero bridge into the new shell; delete `WelcomeController`/`Welcome.vue` (no route since Phase 4); unify `AdminUser`; port admin i18n (`lang/es.json`, `en.json`, `SetUserLocale`).
- Admin visual targets: `ideal10-admin-*` baselines.

## Known gaps / cautions
- Importer (`php artisan site:import-legacy --source-db=… [--source-storage=…] [--dry-run]`) is tested only on a synthetic fixture. Dry-run it on a copy of production ideal-10.com data before cutover; verify tenant hostnames in the `domains` table before any DNS change (old `*.ams.ideal-10.com`).
- `vue-tsc` has ~229 pre-existing errors (`resources/js/private/*`, `shared/format_plugin.ts`); unrelated.
- Visual coverage gaps: invoices/agreements/assessments have no factories (empty states only); payroll creation needs the Financiero DB; calculation-debug screen is debug-only. Routes `admin/tenants/{tenant}` (show) and `predial/buscar` point at missing controller methods (pre-existing).
- Pint moved two barcode facade aliases into imports in `config/app.php` (noise from Phase 0).
- Old `pages_`/`components_` frontend folders are dead code containing Ziggy `route()` calls; delete in Phase 6 with approval.
- The main checkout (`/home/jhdg/ideal10/ams`) has unrelated uncommitted work (persuasive invoice PDFs, `financiero` pointer); leave it alone.

## Next phases after 4
5 New Admin (adopt ideal-10 `AdminLayout`, CRUD pages, re-home Tenants/electronic-payment/Financiero bridge, drop `Welcome.vue`/`WelcomeController`, unify `AdminUser`, port admin i18n) → 6 Bootstrap→Tailwind per surface, guarded by the visual suite → 7 build/CI/deploy/cutover (SSR supervisord program, CI visual job, Coolify domains).
