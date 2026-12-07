# Handoff: ideal-10.com merge (as of 2026-12-07)

Read `docs/plans/ideal10-ecosystem.md` (roadmap of the four stacked branches) and then `docs/plans/ideal10-site-merge.md` (status table at the top). This note is what a new session needs to continue. The **restack reconciliation** is done except for the visual-suite run (see the plan's status table and its "Restack reconciliation" section); Phase 5 is next.

## State of the stack (2026-12-07)
| Branch | State | Remote |
|---|---|---|
| `feature/entity-portals` | Implemented on `main` (`3062076`): Office/Counter rename, `app/Admin` flattened into `app/`, central `entities`/`entity_levels`, morph aliases, Pennant office modules, `migrate:dfu` retired; plus its handoff note (`docs/plans/entity-portals-handoff.md`) | pushed |
| `feature/tenant-settings` | **Plans only** (three `docs(plans)` commits and `docs/plans/tenant-settings-handoff.md`) | pushed |
| `feature/ideal10-site-merge` | Phases 0-4 + restack reconciliation (this note) | pushed |
| `feature/ideal10-oauth-sso` | Plans only | pushed |

On 2026-12-07 the stack was restacked bottom-up (each branch on the tip of the one below) and every branch was pushed with `--force-with-lease`, so all four matched `origin`. SHAs change on every restack, so this note names commits by subject.

- Pre-restack tips are kept as local branches `backup/ideal10-site-merge-pre-restack` (`4707239`), `backup/tenant-settings-pre-restack` (`0d34bf4`) and `backup/ideal10-oauth-sso-pre-restack` (`eda171f`). `wip/site-merge-entity-wizard` (`119e4e1`) is the wizard before it was moved here.
- Because tenant-settings is not implemented yet, the tenant business fields (entity, department, NIT, slogan, address, email, website) are still Admin tenant fields, including in the wizard's new-tenant step. When tenant-settings is implemented, restack this branch on it (expect conflicts in the tenant form, the wizard and `StoreEntityRequest`) and drop those fields from Admin.

## What the 2026-12-06 restack and reconciliation did
- Another session rebased this branch onto the implemented entity-portals. Conflicts were resolved with the new names in `bootstrap/app.php` (admin domains, `site.web` group, `site.*` flash prefix), `AppServiceProvider` (SSR gateway, morph map, Pennant), `config/inertia.php`, `vite.config.ts`, `routes/admin/web.php`, `AdminRoutingTest`, the Ziggy removal and the docs.
- `resources/js/site/components/icons/LockIcon.vue` is now part of "feat(site): serve the ideal-10 marketing site from AMS with SSR". It is intentionally unused; keep it.
- "feat(entities): create entities with a guided wizard" moved the entity creation wizard here from entity-portals: a 7-step Admin wizard at Entidades → Crear entidad (`resources/js/admin/pages/entities/Create.vue`, `EntityController::create/store`, `StoreEntityRequest` with `tenant_mode` none|existing|new and `new_tenant.*`, `tests/Admin/Feature/EntityCreationWizardTest.php`). It can create the entity's tenant and subdomain. Still in Bootstrap style.
- `admin.welcome` stays retired; `tests/Admin/Feature/WelcomeDirectoryTest.php` was deleted with it, and "refactor(admin): delete the unrouted Welcome directory" deleted `WelcomeController`/`Welcome.vue`.
- Reconciliation commits:
  - "refactor(site): merge the site directory entities into the ecosystem entities" unifies `entities`: the site-content migration is now `2026_12_06_080000_create_site_content_tables` (after entity-portals' table) and only adds `entities.client_id` plus `entity_links` as product links (`App\Enums\EntityLinkKind`: financiero, website, other; no logo column). `App\Site\Models\Entity` and `HasLogo` are gone; `App\Models\Entity` has `client()`, `links()`, `logo_url` (`branding.logo`, a URL or public-disk path, else the client logo) and `initials`. Every Site model has a morph alias. `site:import-legacy` matches entities by slug or creates directory-only ones, turns sub-entities into child entities with a product link, prefixes a child slug with the parent slug when it collides, and reports and skips rows it cannot place.
  - "test(visual): follow the Office rename and give the visual tenant its entity" points the visual specs at `/office/...` (surfaces keep the `private`/`public` names so baselines keep their paths) and gives the visual tenant its entity after its seeders run (so seeded ULIDs do not shift).
  - Two `docs(plans)` commits update the plan and this note.
- Verified: `tests/Site`, `tests/Admin/Unit/MorphMapTest.php` and the entity-portals entity tests (model, controller, wizard, backfill, provisioning): 105 passed. **Not run:** the visual suite and the full PHPUnit suite (ask the user first).
- Choices to confirm with the user: the importer's `*.ideal-10.com` → `financiero` heuristic (other hosts → `website`); the Site slug auto-generation test was replaced (slugs now come from the entity forms); `entity_links` dropped its logo column.

## Where things are
- Branch `feature/ideal10-site-merge`, worktree `.claude/worktrees/ideal10-site-merge` (own `vendor`, `node_modules`, `.env`, `public/build`, all gitignored; do **not** symlink vendor, it autoloads the main checkout). No PR yet.
- Stacked on `feature/tenant-settings` (worktree `.claude/worktrees/tenant-settings`), which is stacked on `feature/entity-portals` (`.claude/worktrees/entity-portals`), which is based on `main`. `feature/ideal10-oauth-sso` (`.claude/worktrees/ideal10-oauth-sso`) is stacked on this branch. When a lower branch is rewritten, restack with `git rebase --onto <new tip> <old tip>` and push with `--force-with-lease` (rules in the roadmap). Edit the roadmap only on `feature/entity-portals`.
- Source to port: `/home/jhdg/ideal10/ideal-10.com` at commit `e49be02` (Laravel 12, Inertia v2 + Vue SSR). Never modify that repo; port from it.
- Phases 0-4 and the reconciliation are committed and pushed. The branch was rebased on 2026-12-05 and again on 2026-12-06, so older SHAs quoted in the plan predate those rebases (use `git log --grep` to find the commits).
- Names are the entity-portals ones: `App\Office`, `App\Counter`, `/office`, guards and routes `office.*`/`counter.*`, `App\Models\AdminUser`, controllers in `app/Http/Controllers`, frontend in `resources/js/{admin,office,counter,site,shared}`. `dfu:` commands are now Financiero → AMS tools.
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

## Next session: first steps
1. Run the visual suite (steps above, all three viewports) and confirm the Office/Counter baselines still match after the restack; fix or explain any diff. Then run `site.spec.ts` (below). Ask before the full PHPUnit suite.
2. Start Phase 5 with the ideal-10 `AdminLayout`, then the unified Entities pages and the wizard (starting points below).

## Phase 4 leftovers
- Visual parity of the Site is **not yet run**: `just visual-build`, `just visual-prepare`, `just visual-serve`, then `tests/Visual/run.sh site.spec.ts` (compares with `ideal10/site/*`; the spec skips under `--update-snapshots` so AMS never overwrites the ideal-10 baselines). Fix any diffs before Phase 6 relies on them.
- Production SSR process (`node bootstrap/ssr/ssr.js`, supervisord) is Phase 7; until then the Site falls back to client rendering.

## Phase 5 starting points (new Admin panel, after the restack reconciliation)
- Adopt ideal-10 `AdminLayout` and its CRUD pages (services, clients, product modules, interest links, support phones, admin users) under `resources/js/admin`, importing `resources/css/ideal10/admin-shell.css`.
- Port the dashboard pieces left out of Phase 4: `SiteHealth`, `VisitStats` (into `app/Admin/Support` or `app/Site/Support` by owner) and the product-module image prune command; plus their ideal-10 tests (stats/dashboard tests from `VisitTrackingTest` were skipped).
- Merge ideal-10's Entities admin with the entity-portals entity CRUD into one Entities page set (directory, products, AMS tenant/domains/portals/modules; no business fields, those are Office `entity_settings`). Re-home the tenant-scoped electronic payment settings and the Financiero bridge into the new shell. Add the Site directory (`/entidades`) and the read-only Admin directory on the unified `entities`. Fold in the entity creation wizard (`resources/js/admin/pages/entities/Create.vue`, `EntityController::create/store`, `StoreEntityRequest`, moved here from entity-portals): restyle it in the ideal-10 Admin style, keep its explanations and review step, and once tenant-settings lands keep only the subdomain and AMS-level fields in its new-tenant step. Unify `AdminUser`, and port the admin i18n (`lang/es.json`, `en.json`, `SetUserLocale`).
- Design mockup of the re-homed Admin on the unified entity model: https://claude.ai/artifact/JL7PP6TsQg14hNrtzBfp1H (dashboard, Entities list and form, Admin directory, payments, Financiero bridge, and the Site `/entidades` page; private to the user's current account, the older mockup on their previous account is stale). Undecided in the plan: the "Desvincular AMS" action, portal colour pickers, the public directory's button labels ("Pagos y consultas" = Counter, "Acceso funcionarios" = Office) and which entities it lists (open question in the roadmap).
- Admin visual targets: `ideal10-admin-*` baselines.

## Known gaps / cautions
- Importer (`php artisan site:import-legacy --source-db=… [--source-storage=…] [--dry-run]`) is tested only on a synthetic fixture. Dry-run it on a copy of production ideal-10.com data before cutover; verify tenant hostnames in the `domains` table before any DNS change (old `*.ams.ideal-10.com`).
- `vue-tsc` has ~229 pre-existing errors (`resources/js/office/*`, formerly `private`, and `shared/format_plugin.ts`); unrelated.
- Visual coverage gaps: invoices/agreements/assessments have no factories (empty states only); payroll creation needs the Financiero DB; calculation-debug screen is debug-only. Routes `admin/tenants/{tenant}` (show) and `predial/buscar` point at missing controller methods (pre-existing).
- Pint moved two barcode facade aliases into imports in `config/app.php` (noise from Phase 0).
- Old `pages_`/`components_` frontend folders are dead code containing Ziggy `route()` calls; delete in Phase 6 with approval.
- The main checkout (`/home/jhdg/ideal10/ams`) has unrelated uncommitted work (persuasive invoice PDFs, `financiero` pointer); leave it alone.

## Next phases after 4
R restack reconciliation (done 2026-12-06; visual run pending) → 5 New Admin (adopt ideal-10 `AdminLayout`, CRUD pages, unified Entities with the creation wizard, re-home payment settings and the Financiero bridge, Site and Admin directories, unify `AdminUser`, port admin i18n) → 6 Bootstrap→Tailwind per surface, guarded by the visual suite → 7 build/CI/deploy/cutover (SSR supervisord program, CI visual job, Coolify domains).
