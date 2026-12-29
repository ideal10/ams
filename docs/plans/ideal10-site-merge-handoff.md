# Handoff: ideal-10.com merge (as of 2026-12-26: help and publications ported from ideal-10.com)

Read `docs/plans/ideal10-ecosystem.md` (roadmap) and then `docs/plans/ideal10-site-merge.md` (status table at the top). This note is what a new session needs to continue. The 2026-12-26, 2026-12-22 and 2026-12-21 sections are the current state; the older sections are history.

The order of the stack is in `docs/plans/ideal10-ecosystem.md`, "Landing order"; the current tips, pins and backups are in `docs/plans/stack-handoff.md` (on `feature/ica-tax`). Tips, base commits, push states and `backup/*` names below are history: those hashes were rewritten by later restacks and the backups named here were deleted on 2026-12-26.

On 2026-12-28 these commits left this branch because they belong lower. To `feature/treasury-transaction-interim-log`: "pick the property for new documents from a modal", "flash non-field errors for the layout toast", "link the missing interest rate error to the interest rates page" and "flash the Financiero posting retry and resolve errors". To `feature/entity-portals`: the job failed on a fatal memory error and its test fixture, and the audit of a central model first read inside a tenant. The sections below still describe them.

## 2026-12-29: ideal-10.com `1487b29`

ideal-10.com is ported up to `1487b29` (tag 2026.12.19), checked commit by commit from `e49be02`. The only change after `58968e1` was the entities create-form fix: the `entities` redirect answers GET only, so cached routes still reach `EntityController@store` (test in `EntityControllerTest`). The limit on wrong tokens stays unported: the bridge's `auth:financiero_service` runs before `throttle:financiero-api` on every bridge route, an existing design that is not specific to the Site.

## 2026-12-26: Financiero's help and general publications

Ported from ideal-10.com `58968e1` (14 commits after `e5b6208`, the previous source commit), in its final state:
- Admin group **Financiero**: Ayuda (`help_modules`, `help_articles`; permission `help`) and Publicaciones (`publications`), central tables in `2026_12_26_190000_create_help_and_publications_tables`. The editor's images are shared code now (`HasEditorImages`, `UploadsEditorImages`), and the daily prune is `site:prune-editor-images`.
- **One API, not two** (user's decision): the site's `/api/financiero`, its `ApiToken` and the Conexión screen are not ported. Financiero reads the content through the bridge (`/office/api/financiero/content/...`, ability `content:read`; see `docs/financiero-bridge.md`). `2026_12_26_190100_grant_content_read_to_financiero_tokens` adds the ability to the tokens already minted.
- `site:import-legacy` brings the three tables and their images. The tokens and the `financiero-connection` and `help.tokens` permissions stay behind; the report says so.
- Not ported on purpose: `app:import-financiero-help` (already run in production, its articles arrive with the import) and the limit on wrong tokens (the bridge authenticates before it limits, in every route).
- **Financiero companion** (new): `feature/ideal10-site-merge`, on `feature/treasury-transaction-interim-log` and below `feature/ideal10-oauth-sso`. `AMS\Content` replaces `App\Ideal10` and the `IDEAL10_API_*` settings. Its tests: `tests/Unit/{AMS,Help,Home}`. An entity without an AMS tenant or bridge loses the help and the general publications there.
- Release order for this feature: AMS first, then Financiero.
- Tests: `tests/Admin/Feature/{HelpModule,HelpArticle,Publication}ControllerTest`, `tests/Office/Feature/Api/Financiero/Content`, `tests/Site/Feature/ImportLegacySiteTest`.
- Pending: nothing here was opened in a browser. The visual list (`tests/Visual/support/admin-pages.ts`) and the seeder have the new pages, but the `ideal10-*` baselines still come from `e5b6208`: capture them again at `58968e1`, since the menu has one more group (the site also shows Conexión there, which AMS does not).

## 2026-12-22: operator tools (tenants, features, script editor)

Asked after enabling features through the command runner was too clumsy. The branch below (`feature/admin-command-runner`) already has the `script` kind and the editor props (`help`, `tenants`, `entities`, `features`).
- `TenantFeatureSwitcher` (`app/Services`) is the one way to switch a feature: copy-settings before `tenant-settings`, refusal of `FEATURES_FORCE_OFF` features (the command passes `evenIfForcedOff`, keeping its old behaviour), an activity on the tenant per real change. `tenants:feature` uses it.
- `TenantFeature::requires()` / `recommends()` (both empty for the features of this branch) and `options()` / `activeByTenant()` for the screens. `feature/ica-tax` fills `requires()`. The bridge has no features of its own since 2026-12-31: AMS asks each Financiero what it can do (`docs/financiero-bridge.md`).
- Entidades → Tenants (`/admin/tenants`, `tenants/Index.vue`, permission `entities.*`: the item shares the directory's matrix row, so `AdminPermissions::sections()` skips repeated keys). The directory's pattern no longer claims `admin.tenants.*`. `POST /admin/tenants` now answers 405 instead of redirecting.
- Sistema → Funcionalidades (`/admin/funcionalidades`, `tenant-features/Index.vue`, new matrix section `tenant-features` with `view`/`update`; run `app:sync-admin-permissions` on deploy).
- Command runner: CodeMirror 6 packages pinned (`@codemirror/*`, `@lezer/highlight`), `CommandScriptEditor.vue` (async chunk, about 360 kB) and `InsertPanel.vue`, "Script de comandos" as the default kind, per-line errors (`script.<line>`), `?tenant=<id>` prefill, `Show.vue` per-line sections.
- Known, not fixed: `npm run build` and `vue-tsc` fail on `@/routes/site/*` unless Wayfinder is generated with `APP_SITE_DOMAINS` set (e.g. `APP_SITE_DOMAINS=localhost npm run build` passes). `WelcomeDirectoryTest` and `SiteMergeFlagsOffTest` fail locally with "Inertia page component file [Welcome] does not exist" (unchanged by this work).

## 2026-12-21: restack onto pdf-document-restyle and land dark

### Where things are
- This branch sits on `feature/pdf-document-restyle` and below `feature/ideal10-oauth-sso`.
- Worktree `.claude/worktrees/ideal10-site-merge` (own `vendor`, `node_modules`, `.env`; never symlink vendor). Pushed with `--force-with-lease`; no PR.
- Backup: `backup/ideal10-site-merge-pre-restack-2026-12-21` (pushed) = the pre-restack tip `f374dd86`, based on the old tenant-settings tip `b5d39f8e` (deleted since).

### What the restack did
- `git rebase --onto c9e5d00c b5d39f8e` (the old base is the old `feature/tenant-settings` tip). 90 commits replayed; "fix(admin): return to central when a tenant's settings cannot be read" dropped out because the dark tenant-settings keeps payment settings central again (the controller no longer runs inside tenants).
- Conflicts were resolved on the new names; then every file the branch touched was checked by a three-way merge (base `b5d39f8e`, ours `c9e5d00c`, theirs `f374dd86`) against the result. Remaining differences are deliberate: import order, the command runner routes and `commandRunnerAvailable` (later replaced), the central payment settings (routes `electronic-payment-settings` with `except('show')`, the Index/Edit pages and the entity's payment counts read the central table), `TenantController` / `UpdateTenantRequest` keeping the business fields while `tenant-settings` is off, and the visual seeder writing both settings copies.

### Commits on top (by subject)
- `fix(treasury): flash the Financiero posting retry and resolve errors`, `fix(admin): count the entity's payment settings from the central table`, `test(visual): seed the visual tenant's letterhead into both settings copies`: follow-ups of the lower branches.
- `feat(admin): edit the tenant's business data from its entity until tenant-settings`: the tenant pages are gone, so the entity's AMS section edits main's business fields and the PDF logo/signature while the tenant has `tenant-settings` off.
- `feat(admin): move the command runner into the IDEAL.10 Admin shell`: `command-runs/Index.vue` and `Show.vue` in the Tailwind panel, a "Sistema" sidebar item shown only to users `EnsureCommandRunnerIsAvailable` lets in; the old Bootstrap Admin layout is deleted with its last user.
- `feat(site): keep the Site dark until APP_SITE_DOMAINS lists the domain`: new `tenancy.site_domains` (`APP_SITE_DOMAINS`, empty by default) and `App\Site\Support\SiteDomains`. Site routes are registered only on admin domains in that list; the others get main's welcome page back at `/` (`WelcomeController`, route `admin.welcome`, own Bootstrap bundle `welcome.blade.php` / `welcome.ts` / `welcome.scss` / `resources/js/welcome/pages/Welcome.vue`). The Site 404 page only renders on Site domains. Outside the Site, links to Site routes fall back (tenancy `onFail`, `BrandedMail` footer, `SupportPhone::publicHref()`, the Admin interest-link download URL). `phpunit.xml` and `.env.visual` set `APP_SITE_DOMAINS` so the Site tests keep running; `tests/Admin/Concerns/BootsWithTheSiteDark` boots without it.
- `refactor(counter): start the Echo client from a module both bundles share` (`resources/js/counter/echo.ts`).
- `feat(counter): restyle the Counter in the IDEAL.10 design behind counter-restyle`: `TenantFeature::CounterRestyle`; the Counter Inertia middleware picks `counter` or `counter-tailwind` as root view per request and suffixes the asset version with `-restyle`; all 8 Counter pages, the layout, navbar, footer and components converted under `resources/js/counter/tailwind`.
- Docs: `docs/deployment.md`, `docs/es/despliegue.md`, `docs/frontend-guide.md`, `docs/es/guia-frontend.md`, `docs/architecture.md`, `docs/es/arquitectura.md`, the plan and this note.

### Flags off (what deploying this branch changes)
With `APP_ADMIN_DOMAINS`, `APP_SITE_DOMAINS` unset and `counter-restyle` off for every tenant:
- every central domain serves Admin, `/` is main's welcome page, no apex redirects, Site URLs answer the framework 404;
- the Counter renders the Bootstrap layout and pages as before;
- nothing new is sent to Financiero or anywhere else (this branch adds no Financiero call).
- Covered by `tests/Admin/Feature/SiteMergeFlagsOffTest`, `tests/Admin/Feature/WelcomeDirectoryTest`, `tests/Counter/Feature/CounterRestyleFlagTest` and `tests/Counter/Unit/CounterRestylePagesTest`.
- What changes anyway (cannot be flagged): the Admin itself is the new IDEAL.10 Tailwind panel (operators only; roles migrate every existing admin to Super admin), the additive central migrations (site content, admin email/flags, admin permission tables, contact messages and policy versions, central password reset tokens), Ziggy removed in favour of Wayfinder, and the schedule entries for Site visit pruning and product-module image pruning (harmless with no Site data).

### Judgement calls
- The Site gate is a separate env (`APP_SITE_DOMAINS`) rather than "Site on when `APP_ADMIN_DOMAINS` is set", so Admin domains can be restricted before the marketing site goes live; the Site needs both.
- The welcome page keeps main's Bootstrap look in its own bundle instead of being ported to Tailwind, since it disappears at the Site cutover. Its "Acceso administrativo" link is a plain link (full load), and an Inertia visit to `/` from the Admin bundle gets a 409 location reload.
- Counter: converted whole (8 pages) rather than page by page, with both designs complete. The Tailwind bundle has no Bootstrap underneath, so it ships preflight, but keeps the `tw:` prefix as Office does so components can be shared later. Icons stay on the Bootstrap Icons font (imported from the Tailwind entry). The navbar dropdowns are Vue state (no Bootstrap JS); the Impuesto Predial submenu opens on hover and focus.
- Admin links to Site pages (Wayfinder URLs in the Admin content sections) point at URLs that answer 404 while the Site is dark; the content can still be edited.

### Deferred (not run in this session; the user deferred all test runs)
- No PHPUnit, no `npm run build`, no `vue-tsc`, no visual runs. Only `php -l`, pint, commitlint and a Vue SFC compile check of the new files.
- Tests to run, in this worktree's own database (after a server restart, first `php artisan migrate:fresh --seed --no-interaction --force --env=testing` with the same `-e` flags):
  - full suite: `docker exec -u sail -e DB_HOST=mariadb-testing -e DB_DATABASE=testing_ideal10_site_merge ams-laravel.test-1 bash -lc 'cd /app/.claude/worktrees/ideal10-site-merge && php artisan test --parallel --processes=$(nproc) --compact'`
  - focused: add `--filter='SiteMergeFlagsOffTest|WelcomeDirectoryTest|CounterRestyleFlagTest|CounterRestylePagesTest|AdminCommandRunTest|EntityControllerTest|AdminDomainsTest|AdminRoutingTest|InterestLinkControllerTest|TenantFeaturesOffTest'`
  - build: `DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_DRIVER=array npm run build` (client + SSR), then `npx vue-tsc --noEmit -p tsconfig.json` for the new Counter and welcome files.
  - visual: Counter baselines are Bootstrap-era and stay valid with the flag off; the restyled Counter has no baselines yet.
- `ForgivenessControllerTest::test_download_document_streams_the_uploaded_file` was known to end the PHP process when run after other files (2026-12-12); watch for it.

### Next steps
1. Run the deferred tests above and fix what fails.
2. Visual baselines for the restyled Counter (turn `counter-restyle` on for the visual tenant in a separate spec).
3. Office to Tailwind (Phase 6 continues), then Phase 7 (SSR process, CI, cutover: set `APP_ADMIN_DOMAINS` and `APP_SITE_DOMAINS`, import, DNS).
4. After the cutover: delete the welcome page bundle; after every tenant has `counter-restyle` on: delete the Bootstrap Counter set and the flag.

## State of the stack (2026-12-12, history)
| Branch | State | Remote |
|---|---|---|
| `feature/entity-portals` | Implemented (pushed 2026-12-11), rebased onto `main` (`27cd374`) on 2026-12-10: Office/Counter rename, `app/Admin` flattened into `app/`, central `entities`/`entity_levels`, morph aliases, Pennant office modules, `migrate:dfu` retired. Owns `docs/plans/ideal10-ecosystem.md` | rewritten locally, not pushed |
| `feature/tenant-settings` | Implemented (pushed 2026-12-11) (steps 2-8) plus the 2026-12-10 changes (logo/signature and payroll operator edited in Office, `tenants:copy-settings` copies every tenant). Step 9 cleanup is a later release; no PR yet. See `docs/plans/tenant-settings-handoff.md` | rewritten locally, not pushed |
| `feature/ideal10-site-merge` | Phases 0-5, restack reconciliation (2026-12-06), restack on the implemented tenant-settings, the 2026-12-10 decisions, the Phase 5 Admin rewrite (2026-12-11) and the 2026-12-12 session (property picker, flashed Office errors, Office Tailwind entry) | pushed 2026-12-12 |
| `feature/ideal10-oauth-sso` | Plans only; SSO plan rewritten for one central issuer (2026-12-10). Restacked on this branch's tip on 2026-12-12 | pushed 2026-12-12 |

SHAs change on every restack, so this note names commits by subject. Pushes of rewritten branches go bottom-up with `git push --force-with-lease=<branch>:<old remote sha>`, and only after asking the user. Backup branches (local, keep unless the user says otherwise): `backup/<branch>-pre-main-rebase` (tips before the 2026-12-10 rebase onto `main`), `backup/<branch>-pre-restack` (before the 2026-12-07 restack), `wip/site-merge-entity-wizard` (the wizard before it moved here).

## What the 2026-12-12 session did
Started from the remote stack after Joseph's force-pushed restack of 2026-12-11 (entity-portals gained the embed bridge, Wayfinder action-bar links, property descriptions on the global document lists and the financiero embed docs; this branch gained "feat(treasury): pick the property for new documents from a modal"). Local stack branches were reset to origin; the old local `backup/*` branches were deleted at the user's request.

Commits on this branch (by subject):
- "fix(office): flash non-field errors for the layout toast": every Office controller failure that belongs to no field (property tax calculation, overlapping pending invoice, invoice annulment, agreement payment reversal, property mutation state) is flashed as `office.error` instead of `withErrors(['error' => …])`, and the per-page `errors.error` alerts are gone. Root cause of the picker "not working" on create invoice / create account statement / the others: the create pages calculate the debt first, and on failure redirected back to a global listing that had no `errors.error` alert, so nothing showed. User rule: non-field errors are flashed for the layout's `FlashMessages` toast; `withErrors` is for field validation only.
- "test(visual): cover the property picker dialog": `tests/Visual/office-property-picker.spec.ts` (7 tests, desktop project only). The picker itself is built on the stylebook where it is introduced (treasury-transaction-interim-log), so its four `private-property-picker-*` baselines must be captured again.
- "docs: describe flashed Office errors and Tailwind in Office" (`docs/frontend-guide.md`, the plan's Phase 6).
- "feat(treasury): link the missing interest rate error to the interest rates page": `FlashesCalculationErrors::backWithCalculationError()` (`app/Office/Http/Controllers/Treasury/PropertyTax/Concerns`) flashes `office.error` plus `office.error_action` (`{label, href}`) when the exception's translation key has a fixing page (today only `no_applicable_interest_rate` → `office.treasury.interest_rates.index`, label `office.treasury.flash_actions.interest_rates`). Shared as `flash.errorAction` by `HandleInertiaRequestsBase`; `Alert` renders it as an `alert-link` after the message. Add a key to `CALCULATION_ERROR_ACTIONS` to link another failure.
- This handoff section, the status table and the testing notes ("docs: record the 2026-12-12 session and the stale Office baselines").

Verification: the affected `tests/Office/Feature` controller tests pass (Invoice, AccountStatement, Agreement, AgreementPayment, AuthorizedInvoice, ClearanceCertificate, Exemption, Forgiveness, PersuasiveInvoice, PropertyMutation). `ForgivenessControllerTest::test_download_document_streams_the_uploaded_file` can end the PHP process when run after several other files ("Premature end of PHP process"); it passes alone. Full suite not run. `npm run build` passes; `vue-tsc` reports no errors in the touched files (the existing Office errors remain).

### Stale Office baselines (refresh notes, not refreshed yet)
`ams.spec.ts --grep private` on desktop (2026-12-12, freshly prepared visual DB): 58 passed, 12 failed, all from upstream changes the 2026-12-11 Bootstrap-era baselines ("test(visual): add Bootstrap-era baselines for Admin, Private and Public pages") predate. None come from the Office Tailwind entry (it ships no preflight, and the diffs are content, not styling):
- **Action bar** (entity-portals "refactor(ui): generate the action bar and Nuevo links with Wayfinder instead of Ziggy" adds "Buscar"/"Nuevo" links): `private-treasury-property-show`, `private-treasury-property-{invoices,account-statements,agreements,exemptions,forgiveness,clearance-certificates,authorized-invoices}-index`, `private-treasury-property-invoices-create`.
- **Global document lists** (entity-portals "feat(treasury): describe the property on the global document lists like invoices" changes the filters and empty state): `private-treasury-exemptions`, `private-treasury-forgiveness`.
- **Document settings** (main's persuasive-invoice generation-mode select): `private-settings-document-settings` (already listed as pending in "Visual run" below).
- Tablet and mobile were not run; expect the same pages, plus the persuasive-invoice pages listed below.

To refresh, with the user's approval (the user decides; refreshed PNGs are committed deliberately, one commit per cause):
1. `set -a; . ./.env.visual; set +a; npm run build`, then `tests/Visual/prepare.sh`, then `tests/Visual/serve.sh` in the background.
2. `tests/Visual/run.sh --project=setup --grep-invert "ideal-10"` (the ideal-10 sign-ins need the :8124 server).
3. Per viewport: `tests/Visual/run.sh --no-deps --project=<desktop|tablet|mobile> ams.spec.ts --grep "<page names>" --update-snapshots` with only the pages above, rerunning `prepare.sh` before each viewport. Review every diff image in `tests/Visual/.results` first.
4. Rebuild with the normal `.env` afterwards (`npm run build`), since the visual build bakes the visual hosts.

Notes for this machine: artisan (and therefore `npm run build`, through the Wayfinder plugin) hangs when the Sail containers are down, because the `.env` DB host does not resolve; prefix `DB_HOST=127.0.0.1 REDIS_HOST=127.0.0.1` (fails fast) or start the containers (`docker compose start mariadb valkey` in the main checkout).

## What the 2026-12-10 session did
Restack: `git rebase --onto <tenant-settings tip> <old plan-only tip> feature/ideal10-site-merge`. Only `app/Providers/AppServiceProvider.php` conflicted (imports and Site morph aliases), resolved on tenant-settings' import order without re-sorting. Follow-up commits:
- "refactor(entities): ask the creation wizard only for the new tenant's subdomain": the business fields left the wizard; `SeedEntitySettings` seeds `entity_settings` with the entity name as legal name; extra fields are ignored like in the Admin tenant form.
- "test(visual): seed the visual tenant's letterhead into its entity settings": `VisualSeeder` writes the old letterhead values into `entity_settings` without shifting faker values, ULIDs or timestamps.
- "fix(site): end tenancy before rendering the Site 404 page": a 404 inside `$tenant->run()` (Admin's tenant-scoped payment settings) left tenancy initialized, so the Site 404 page read `support_phones` from the tenant DB (500). Found by `ElectronicPaymentSettingTest`.

The 2026-12-10 decisions (details in the plan's "2026-12-10 decisions"):
- "feat(entities): give every entity one subdomain for its Financiero and AMS hosts" (`entities.subdomain`, validation against the tenant's domains, wizard, backfill, `provisionEntity()`).
- "feat(entities): choose which active entities the Site directory lists" (`entities.is_listed`, `Entity::listed()`).
- "feat(site): import ideal-10 sub-entities as organizations only when they run Financiero" (`site:import-legacy`).
- "feat(entities): build the Financiero, Office and Counter links from the subdomain" (`financieroUrl()`, `counterUrl()`, `officeUrl()`; `EntityLinkKind` is `website|other`; Admin edit page shows the links).
- "docs: describe the entity subdomain, the links built from it and is_listed" (`docs/architecture.md`, `docs/deployment.md`), the plan update, this note and the baseline refresh (see "Verification").

Both new columns were added **in place** to `database/migrations/2026_12_06_080000_create_site_content_tables.php` (not on `main`). A local database that already ran it needs `migrate:fresh` (or a rollback of that migration) to get them.

Answered on 2026-12-10 (formerly "Choices to confirm"): the importer's `*.ideal-10.com` heuristic now means "organization with its own Financiero" (child entity with that subdomain, no stored link), other hosts become product links of the parent; Site slugs come from the entity forms; `entity_links` has no logo column. Admin redesign: no "Desvincular AMS", logo only (colour pickers deferred), directory buttons "Pagos y consultas" (Counter) and "Acceso funcionarios" (Office), `clients` stay separate.

Judgement calls worth a look:
- Legacy top-level ideal-10 entities have no link of their own, so they are matched by slug only and get no subdomain from the import.
- An existing entity matched by subdomain that has no parent is moved under the legacy parent; matched and imported entities are set `is_listed = true`.
- A tenant without a usable domain leaves its entity without a subdomain (no error unless one is typed).
- AMS links use `APP_URL`'s scheme and port; with no subdomain they fall back to the tenant's first domain.
- The current Bootstrap entity form keeps the existing colour text inputs (branding from entity-portals); the redesign drops them.
- Editing a tenant's domains in Admin now re-syncs the entity subdomain (closed in Phase 5).

## Verification (2026-12-10)
See the session report for full output. Summary: `tests/Site` 69 passed; `tests/Admin` 112 passed + 1 failed before the 404 fix (`ElectronicPaymentSettingTest`, now 22/22); `MorphMapTest`, `--filter=EntitySetting`, `--filter=ElectronicPaymentSetting`, `--filter=Routing` green; `npm run build` (client + SSR) passes. Visual suite: see "Visual run" below. Known inherited failure: `tests/Office/Feature/CopyTenantSettingsTest` (tenant-settings code, identical on that branch) fails because `TenantTestCase` seeds a filled `entity_settings` row and the test expects an empty one; it belongs to tenant-settings. **Not run:** the full PHPUnit suite (ask first), `ideal10.spec.ts` (needs the :8124 server).

### Visual run
Run on 2026-12-10 after the restack (prepare before each viewport): `ams.spec.ts` desktop 80/85, tablet 78/85, mobile 79/85; `site.spec.ts` 24/24. `ideal10.spec.ts` not run. Payment-settings pages and the Site matched. Every diff traces to a lower branch:
- **Refreshed** in "test(visual): refresh the Admin tenant baselines after the tenant settings restack" (tenant-settings removed the business fields from the Admin tenant list/form; the dashboard shows the same list): `admin-dashboard-{desktop,tablet}`, `admin-tenants-index-{desktop,tablet}`, `admin-tenants-create-{desktop,tablet,mobile}`, `admin-tenants-edit-{desktop,tablet,mobile}`. The other viewports of these pages stayed under the threshold.
- **Still failing, NOT refreshed** (refreshing them was refused by the permission check because they were outside the expected list; the user decides): `private-settings-document-settings-{desktop,tablet,mobile}` (main's persuasive-invoice generation-mode select, default "Generación masiva"), `private-treasury-persuasive-invoices-{tablet,mobile}` and `private-treasury-property-persuasive-invoices-index-{tablet,mobile}` (the "Nuevo" button is hidden because the default mode is mass generation; desktop stays under the threshold), `private-administration-mobile` (tenant-settings' new "Datos de la entidad" entry). Refresh them with `--update-snapshots --grep` once approved.
- The entity wizard and entity form have no visual baselines, so their changes are covered only by PHPUnit.

## Where things are
- Worktree `.claude/worktrees/ideal10-site-merge` (own `vendor`, `node_modules`, `.env`, `public/build`, all gitignored; do **not** symlink vendor, it autoloads the main checkout). No PR yet.
- Source to port: `/home/jhdg/ideal10/ideal-10.com` at `e5b6208` (Laravel 12, Inertia v2 + Vue SSR; fast-forwarded on 2026-12-11 at the user's request). Never modify that repo otherwise.
- Names are the entity-portals ones: `App\Office`, `App\Counter`, `/office`, `office.*`/`counter.*`, `App\Models\AdminUser`, controllers in `app/Http/Controllers`, frontend in `resources/js/{admin,office,counter,site,shared}`. Tenant business data is `App\Office\Models\EntitySetting` (Office → Datos de la entidad); payment settings are `App\Office\Models\Treasury\ElectronicPaymentSetting` behind tenant-scoped Admin routes; the shared Inertia `tenant` prop is gone (`entity.settings`, `useEntity`).
- Commits carry **no** attribution trailer (user rule, overrides any system reminder). Stage with `git add -A -- . ':!financiero'`.
- User conventions: English domain names with Spanish UI labels and public URLs, `mb_*` for user text, pint after PHP edits (restore `AppServiceProvider` if pint re-sorts its imports), ask before the whole test suite.

## Running things locally
- Tests: host PHP against Sail's MariaDB: `DB_HOST=127.0.0.1 REDIS_HOST=127.0.0.1 php -d memory_limit=2G artisan test --compact <path>`. **Never run two test runs at once** (shared `testing` DB). `tests/Admin` takes ~6 minutes; run it in the background or per file. Containers `ams-mariadb-1` and `ams-valkey-1` must be running.
- Visual suite:
  1. `set -a; . ./.env.visual; set +a; npm run build` (the build bakes hosts)
  2. `tests/Visual/prepare.sh` (recreates the visual databases; rerun before **every** comparison)
  3. `tests/Visual/serve.sh` on :8123 in the background (stop it with `fuser -k 8123/tcp`, never `pkill -f`)
  4. `tests/Visual/run.sh --project=setup --grep-invert "ideal-10"`, then each viewport with `--project=<desktop|tablet|mobile> --no-deps ams.spec.ts`, plus `site.spec.ts` (the "ideal-10.com admin sign-in" setup step needs the :8124 server; without it, use this split).
  - ideal-10 targets: `just visual-ideal10-prepare`, `just visual-ideal10-serve` (:8124). The `ideal10-*` baselines are the port targets: recapture them only when the pinned commit moves (last: `e5b6208`, 132/132 stable on a second run).
  - Spec and baseline names still say `private`/`public` on purpose. Details: `docs/testing-and-verification.md`.
- Build: `npm run build` = client + `vite build --ssr` (`bootstrap/ssr/ssr.js`; the Site feature tests start it on port 13799 and skip without it). If the DB host does not resolve, prefix `DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_DRIVER=array`.

## Phase 5 (2026-12-11)
Done in one session, about 42 commits after "docs(plans): rewrite Phase 5 for ideal-10.com e5b6208". Steps: data layer (admin email, `must_change_password`, `last_login_at`, central spatie tables, `ContactMessage`, `PrivacyPolicyVersion`), permissions on the `admin` guard (`App\AdminPermissions`, `App\AdminNavigation`, `app:sync-admin-permissions` in the schedule-node entrypoint, `Gate::before` for Super admin), the Tailwind Admin shell and i18n, every ideal-10 admin page, the Site contact/policy changes, then the merged entity pages and the re-homed AMS pages. Verification at the tip: `tests/Admin/Feature` 437 with only the known order-dependent `AdminDomainsTest::test_tenant_only_domain_apex_redirects_to_the_first_admin_domain` failing, `tests/Admin/Unit` 14, `tests/Site` 115, `npm run build` and `vue-tsc` (admin and site) clean. Run `tests/Admin/Feature`, `tests/Admin/Unit` and `tests/Site` as separate `vendor/bin/phpunit` processes; all of `tests/Admin` in one process crashes PHP at `MorphMapTest`. The full suite was not run.
Visual: `tests/Visual/admin.spec.ts` compares the Admin with the `ideal10-*` baselines (run it after `just visual-prepare` with the AMS server on :8123; run the "admin sign-in" setup twice for the audit page). Known diffs are listed in the plan.

## Next session: first steps
0. Refresh the stale Office baselines listed in "Stale Office baselines" once the user approves.
1. Phase 6 (Office + Counter from Bootstrap to Tailwind), guarded by the visual suite. Delete the dead `pages_`/`components_` folders with approval.
2. Optional: visual baselines for the wizard steps and the payment-setting edit page; a nav link to `/entidades` if the user wants one (it changes every Site baseline).
3. Roadmap edits belong on `feature/treasury-transaction-interim-log` only (`docs/plans/ideal10-ecosystem.md`).

Design mockup of the re-homed Admin: https://claude.ai/artifact/JL7PP6TsQg14hNrtzBfp1H (private to the user's current account; it predates the 2026-12-10 decisions on links and colour pickers).

## History: the 2026-12-06 restack and reconciliation
- This branch was rebased onto the implemented entity-portals. Conflicts were resolved with the new names in `bootstrap/app.php` (admin domains, `site.web` group, `site.*` flash prefix), `AppServiceProvider`, `config/inertia.php`, `vite.config.ts`, `routes/admin/web.php`, `AdminRoutingTest`, the Ziggy removal and the docs.
- "feat(entities): create entities with a guided wizard" moved the 7-step Admin creation wizard here from entity-portals.
- "refactor(site): merge the site directory entities into the ecosystem entities" unified `entities` (site-content migration after entity-portals' table, `client_id`, `entity_links` as product links, Site models aliased, importer merging by slug). "test(visual): follow the Office rename and give the visual tenant its entity" and "refactor(admin): delete the unrouted Welcome directory" completed it.
- The visual suite was verified on 2026-12-07 (`ams.spec.ts` 255/255 on three viewports, `site.spec.ts` 24/24; 24 AMS baselines refreshed in "test(visual): refresh Admin and document settings baselines after the restack").
- The restack onto the implemented tenant-settings, pending at the time, was done on 2026-12-10 (above).

## Phase 4 leftovers
- `ideal10.spec.ts` recaptured at `e5b6208` on 2026-12-11 (see `docs/testing-and-verification.md` for running it without the AMS server).
- Production SSR process (`node bootstrap/ssr/ssr.js`, supervisord) is Phase 7; until then the Site falls back to client rendering.

## Known gaps / cautions
- Importer (`php artisan site:import-legacy --source-db=… [--source-storage=…] [--dry-run]`) is tested only on a synthetic fixture. Dry-run it on a copy of production ideal-10.com data before cutover and review its "not imported" and "not matched" lines; verify tenant hostnames in the `domains` table before any DNS change (old `*.ams.ideal-10.com`).
- `vue-tsc` has pre-existing errors in `resources/js/office/*` and `shared/`; none in Admin or Site.
- Visual coverage gaps: invoices/agreements/assessments have no factories (empty states only); payroll creation needs the Financiero DB; the entity pages and the Office entity-settings page have no visual baselines. Route `predial/buscar` points at a missing controller method (pre-existing).
- Old `pages_`/`components_` frontend folders are dead code (Ziggy `route()` calls, old `useTenant`); delete in Phase 6 with approval.
- The main checkout (`/home/jhdg/ideal10/ams`) has an unrelated dirty `financiero` submodule pointer; leave it alone.

## Next phases
6 Bootstrap→Tailwind per surface, guarded by the visual suite → 7 build/CI/deploy/cutover (SSR supervisord program, CI visual job, Coolify domains).
