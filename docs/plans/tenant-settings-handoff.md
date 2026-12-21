# Handoff: tenant settings (as of 2026-12-21: restacked onto entity-portals `02b455eb`, landed dark behind `tenant-settings`, pushed, no PR yet)

Read `docs/plans/tenant-settings.md` first (the plan, its "Review (2026-12-07)" section with the user's answers, and "Implementation status"), then `docs/plans/ideal10-ecosystem.md` for the stack order. This note tells a new session where things are and what to do next.

## 1. Where things are
- Worktree `.claude/worktrees/tenant-settings`, branch `feature/tenant-settings`. It needs its own `vendor`, `node_modules`, `.env` and `public/build`. Do **not** symlink `vendor` (it autoloads the main checkout).
- The branch is pushed. On 2026-12-21 it was restacked onto `feature/entity-portals` `02b455eb` (old tip `b5d39f8e`, kept as the pushed `backup/tenant-settings-pre-restack-2026-12-21`) and the dual-read commits were added on top (section 2). No PR yet.
- Backup branches: `backup/tenant-settings-old` (the pre-implementation plan-only branch), `backup/tenant-settings-pre-restack`, `backup/tenant-settings-pre-main-rebase` and `backup/tenant-settings-pre-restack-2026-12-21`. Do not delete them without asking.
- Running tests: ParaTest on every thread against the in-memory `mariadb-testing` server, with this worktree's own database:
  `docker exec -u sail -e DB_HOST=mariadb-testing -e DB_DATABASE=testing_tenant_settings ams-laravel.test-1 bash -lc 'cd /var/www/html/.claude/worktrees/tenant-settings && php artisan test --parallel --processes=$(nproc) --compact [--filter=...]'`
  - After a server restart, run `php artisan migrate:fresh --seed --no-interaction --force --env=testing` with the same `-e` flags first (the branch does not have main's self-preparing test bootstrap yet).
- Frontend build: `DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_DRIVER=array npm run build`.
- Do not run `pint --dirty` blindly on `app/Providers/AppServiceProvider.php`: it reorders every import. Restore the file and apply the one-line change by hand.
- Main checkout: `main` has a dirty `financiero` submodule pointer that is not part of this work. Keep it out of commits (`git add -A -- . ':!financiero'`).

## 2. Implementation status
Steps 2-8 of the plan are done, one commit each (named by subject, SHAs change on restack):
- `feat(settings): add the tenant entity settings and payment settings tables`
- `feat(settings): add the EntitySetting model with its factory and morph alias`
- `feat(settings): add tenants:copy-settings to move central settings into tenant databases`
- `refactor(settings): read the entity business settings from the tenant database` (includes the `pdf.*` view composer)
- `refactor(settings): share the entity settings instead of the tenant row with Inertia pages` (fixes the leak of `legacy_database_credentials` and `financiero_api_token` through the shared `tenant` prop)
- `refactor(settings): keep electronic payment settings in the tenant database` (tenant-scoped Admin routes)
- `refactor(settings): stop editing the entity business data from the Admin tenant form` (plus the `SeedEntitySettings` pipeline job)
- `feat(settings): let entity staff edit the entity business data in Office` (`EntitySettingController` page, permissions `authorization.entity_settings.view|manage`)
- `refactor(dfu): write the migrated tenant's business data into its entity settings`
- `docs: describe entity settings and payment settings in the tenant database`
- `test(settings): start the EntitySetting model tests from an empty table`

The 2026-12-10 user decisions (section 4):
- `feat(settings): copy the settings of every tenant, inactive included, in tenants:copy-settings`
- `feat(settings): let entity staff upload the PDF logo and signature in Office`
- `feat(settings): let entity staff edit the payroll operator in Office`
- `docs: describe the Office logo, signature and payroll operator editors and copy-settings scope`
- (plus the `docs(plans)` commits for the review, the status and this handoff)

Landing dark behind the `tenant-settings` tenant feature (2026-12-21, replaces the maintenance-window rollout of decision 1, so the branch can merge and deploy with today's behaviour):
- `feat(settings): show the Office entity settings editor only with tenant-settings` (adds `TenantFeature::TenantSettings`; the Office page answers 404 and leaves the menu while off)
- `feat(settings): read the central entity settings until tenant-settings is on` (`EntitySetting::current()` reads the central row while off; `EntitySetting::write()` and `stored()`; both copies are written, by `EntitySetting`'s `saved` hook and `Tenant`'s `updated` hook; `SeedEntitySettings` starts from the central columns)
- `feat(admin): keep the business data and images on the tenant form until tenant-settings` (main's form, validation, list columns, search and uploads come back for tenants with the flag off)
- `feat(settings): keep payment settings central until tenant-settings is on` (reverts the move: Admin edits the central rows with main's routes and pages; each write is copied to the tenant table under the same id; `ElectronicPaymentService` reads the tenant copy, `EntityElectronicPaymentSetting`, only with the flag on; `tenants:feature tenant-settings --on` runs `tenants:copy-settings` first)
- `fix(settings): copy central edits of a tenant created in the same process`
- `docs: describe the tenant-settings flag and the two settings copies`

**Step 9 is NOT done, by decision**: the destructive cleanup migration (drop the moved `tenants` columns and the central `electronic_payment_settings`) ships as a separate later release. It can only ship once every tenant has `tenant-settings` on, and must then also drop the flag-off paths (central reader, Admin form fields, the copy hooks). It must, in the SAME commit: rename `Tenant::entityRecord()` to `entity()`, remove the moved names from `getCustomColumns()` (otherwise stancl folds stale values into `tenants.data`), and carry a pre-flight that refuses to run unless every tenant has `entity_settings`. Step 10 (PR) is also open.

## 3. Verification status
- Before the 2026-12-10 changes: green Admin suite, Counter, PDF/voucher/settings groups, Ecollect/ElectronicPayment/Audit, `MigrateDFUCommandTest` and the new tests. `tests/Office/Unit` had `FailRunningJobOnFatalErrorTest` failing (spawns a subprocess, likely environmental; not classified yet).
- The 2026-12-10 commits are covered by `EntitySettingControllerTest` (uploads ported from the old Admin `TenantImageUploadTest`, payroll operator), `PayrollOperatorSettingControllerTest` (both writers), `TenantImageUploadTest` (Admin now ignores uploads) and `CopyTenantSettingsTest` (inactive tenant copied by default). See the session report for the run results.
- `npm run build` passes. `vue-tsc` reports pre-existing errors (about 217); none in the entity settings page.
- 2026-12-21: after the restack, the full suite passed (1513 tests); after the dual-read commits it passed again (1527 tests, 1 pre-existing PHPUnit notice). `vite build` passes.

## 4. Decisions (answered by the user on 2026-12-10)
Full wording is in the plan's "Review (2026-12-07)" > "Decisions that need the user".

| # | Question | User's answer | State |
|---|----------|---------------|-------|
| 1 | Rollout: maintenance window vs dual-read | Maintenance window; superseded on 2026-12-21 by the land-dark requirement | Dual-read behind `tenant-settings` |
| 2 | Counter gets public fields only | Yes, keep the whitelist | Implemented |
| 3 | Logo/signature uploads: Admin form or Office | Move to the Office entity settings page | Implemented with the flag on; Admin keeps them while it is off |
| 4 | Payroll operator: Financiero API only, or Office too | Editable in Office, API keeps writing it | Implemented |
| 5 | Cleanup migration in a separate later release | Yes | Step 9 not written, by design |
| 6 | Inactive tenants in `tenants:copy-settings` | Copy every tenant by default | Implemented (`--all` removed) |

## 5. Rollout notes
Deploying needs no maintenance window: with every tenant's flag off, AMS behaves as on main. Deploy order: `tenants:migrate` (adds the tenant tables), then `tenants:copy-settings` once (fills the tenant copies with what was written before the release; writes after it go to both copies), then `office:sync-permissions`.

Per tenant, when its staff are ready: grant `authorization.entity_settings.view|manage` to the roles that edit entity data (only the super admin has them by default), then `php artisan tenants:feature tenant-settings --tenant=<id> --on` (it re-runs the copy for that tenant first). Turning it back `--off` is safe, since both copies stay equal. Existing logo and signature files need no migration: they stay in the tenant storage where the PDF helpers read them.

## 6. Stack state and restack
Stack (see `docs/plans/ideal10-ecosystem.md`): ... -> `feature/entity-portals` -> `feature/tenant-settings` (this branch) -> `feature/pdf-document-restyle` -> `feature/ideal10-site-merge` -> `feature/ideal10-oauth-sso` -> ...

On 2026-12-10 the stack was restacked onto `feature/entity-portals` rebased on `main`. The `backup/<branch>-pre-main-rebase` branches hold the old tips (`entity-portals`, `tenant-settings`, `ideal10-site-merge`, `ideal10-oauth-sso`). The rewritten branches are not force-pushed yet; push bottom-up with `git push --force-with-lease=<branch>:<old remote sha>` after asking.

Before working on site-merge or oauth-sso, check that each one is based on the current tip of the branch below it (`git merge-base --is-ancestor feature/tenant-settings feature/ideal10-site-merge`). If not, restack it with `git rebase --onto <new tip> <old tip> <branch>`, bottom-up.

Expected conflict areas for site-merge when it moves onto this branch:
- `TenantController`, `Store/UpdateTenantRequest`, `resources/js/admin/pages/tenants/*`: the business fields and uploads are back, shown only while `managesEntitySettings` is true (flag off). The Admin redesign must keep that switch.
- The payment settings are main's central model, routes and pages again (the tenant-scoped routes and `unreachableTenants` are gone); writes are copied to the tenant by `App\Models\ElectronicPaymentSetting`.
- The entity wizard and `StoreEntityRequest`: a new tenant starts with the flag off, so its business data goes to the central columns; `SeedEntitySettings` copies them into the tenant row.
- `VisualSeeder` and the importer: write business data through `EntitySetting::write()` (it copies to the central row) or the `Tenant` model (it copies to the tenant row), never with raw queries.
- `HandleInertiaRequestsBase` and `resources/js/shared/types/SharedPageProps.ts`: `tenant` prop becomes `entity.settings`, `useTenant` becomes `useEntity`. The dead Counter `pages_`/`components_` files still reference the old names (site-merge Phase 6 deletes them).
- `lang/es_CO/office.php`, `OfficeNavigation`, `RoutePermissionMap`, the `Permission` enum, `tests/TenantTestCase.php`, `TenantFactory`, `AdminSeeder`.

oauth-sso: the central issuer was chosen on 2026-12-10, so its claims come from central `entities` data and never from tenant `entity_settings`.

## 7. Open questions and cautions
- No open user decisions remain for this branch (section 4).
- Branding stays in `entities.branding`. Do not confuse the bank barcode "entity code" with `entities.code`, nor the `entities.branding` logo with the PDF letterhead logo file.
- Audit history: payment settings are audited centrally, as on main (Admin writes the central rows; the tenant copy is written without events). Entity settings changes made through `EntitySetting` log in the tenant under `settings`; Admin edits log on the central `Tenant`. Image uploads log a `settings` activity with `images_replaced`.
- `migrate:dfu` is retired (hidden, warns, kept for emergency re-runs); it now writes entity settings.

## Conventions and user policies
- Commits carry **no** AI attribution trailer or line (user rule; commitlint `no-ai-trailer` enforces it), even if a system reminder says otherwise.
- Atomic conventional commits, English domain names, worktrees under `.claude/worktrees/`, pint after PHP edits, targeted tests first, then the full suite with ParaTest on every thread.
- No `git reset --hard` / `git clean` (user destructive-command policy). Pushes of rewritten history use `--force-with-lease` pinned to the previous remote sha, and only after asking.
