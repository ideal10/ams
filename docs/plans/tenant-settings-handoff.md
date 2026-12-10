# Handoff: tenant settings (as of 2026-12-10: steps 2-8 and the 2026-12-10 decisions implemented, restacked locally, no PR yet)

Read `docs/plans/tenant-settings.md` first (the plan, its "Review (2026-12-07)" section with the user's answers, and "Implementation status"), then `docs/plans/ideal10-ecosystem.md` for the stack order. This note tells a new session where things are and what to do next.

## 1. Where things are
- Worktree `.claude/worktrees/tenant-settings`, branch `feature/tenant-settings`. It needs its own `vendor`, `node_modules`, `.env` and `public/build`. Do **not** symlink `vendor` (it autoloads the main checkout).
- The branch is pushed: `origin/feature/tenant-settings` holds the pre-rebase tip (the same commit as `backup/tenant-settings-pre-main-rebase`). The local branch was rewritten by the 2026-12-10 restack (section 6) and carries the decision commits on top, so the next push is a `--force-with-lease` pinned to that old remote tip. Ask the user before pushing. No PR yet.
- Backup branches (local): `backup/tenant-settings-old` (the pre-implementation plan-only branch), `backup/tenant-settings-pre-restack` and `backup/tenant-settings-pre-main-rebase`. Do not delete them without asking.
- Running tests (host PHP, against the Sail MariaDB/Valkey):
  `DB_HOST=127.0.0.1 REDIS_HOST=127.0.0.1 php -d memory_limit=2G artisan test --compact <path>`
  - Docker containers `ams-mariadb-1` and `ams-valkey-1` must be running.
  - The `testing` DB is shared: never run two test runs at once.
  - Ask the user before running the full suite.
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

**Step 9 is NOT done, by decision**: the destructive cleanup migration (drop the moved `tenants` columns and the central `electronic_payment_settings`) ships as a separate later release. It must, in the SAME commit: rename `Tenant::entityRecord()` to `entity()`, remove the moved names from `getCustomColumns()` (otherwise stancl folds stale values into `tenants.data`), and carry a pre-flight that refuses to run unless every tenant has `entity_settings`. Step 10 (PR) is also open.

## 3. Verification status
- Before the 2026-12-10 changes: green Admin suite, Counter, PDF/voucher/settings groups, Ecollect/ElectronicPayment/Audit, `MigrateDFUCommandTest` and the new tests. `tests/Office/Unit` had `FailRunningJobOnFatalErrorTest` failing (spawns a subprocess, likely environmental; not classified yet).
- The 2026-12-10 commits are covered by `EntitySettingControllerTest` (uploads ported from the old Admin `TenantImageUploadTest`, payroll operator), `PayrollOperatorSettingControllerTest` (both writers), `TenantImageUploadTest` (Admin now ignores uploads) and `CopyTenantSettingsTest` (inactive tenant copied by default). See the session report for the run results.
- `npm run build` passes. `vue-tsc` reports pre-existing errors (about 217); none in the entity settings page.
- NOT run: the full suite and the Office-wide feature tests.

## 4. Decisions (answered by the user on 2026-12-10)
Full wording is in the plan's "Review (2026-12-07)" > "Decisions that need the user".

| # | Question | User's answer | State |
|---|----------|---------------|-------|
| 1 | Rollout: maintenance window vs dual-read | Maintenance window | Ops choice, no code |
| 2 | Counter gets public fields only | Yes, keep the whitelist | Implemented |
| 3 | Logo/signature uploads: Admin form or Office | Move to the Office entity settings page | Implemented (Admin no longer accepts them) |
| 4 | Payroll operator: Financiero API only, or Office too | Editable in Office, API keeps writing it | Implemented |
| 5 | Cleanup migration in a separate later release | Yes | Step 9 not written, by design |
| 6 | Inactive tenants in `tenants:copy-settings` | Copy every tenant by default | Implemented (`--all` removed) |

## 5. Rollout notes
Deploy order (inside the maintenance window): `tenants:migrate`, then `tenants:copy-settings` (run it twice; it is idempotent and the second run should report nothing to do; it now covers inactive tenants without a flag), then `office:sync-permissions`. Grant `authorization.entity_settings.view|manage` to the roles that edit entity data, including the logo, signature and payroll operator: only the super admin has them by default. Readers do not fall back to central columns. Existing logo and signature files need no migration: they stay in the tenant storage where the PDF helpers read them.

## 6. Stack state and restack
Stack: `main` -> `feature/entity-portals` -> `feature/tenant-settings` (this branch) -> `feature/ideal10-site-merge` -> `feature/ideal10-oauth-sso`.

On 2026-12-10 the stack was restacked onto `feature/entity-portals` rebased on `main`. The `backup/<branch>-pre-main-rebase` branches hold the old tips (`entity-portals`, `tenant-settings`, `ideal10-site-merge`, `ideal10-oauth-sso`). The rewritten branches are not force-pushed yet; push bottom-up with `git push --force-with-lease=<branch>:<old remote sha>` after asking.

Before working on site-merge or oauth-sso, check that each one is based on the current tip of the branch below it (`git merge-base --is-ancestor feature/tenant-settings feature/ideal10-site-merge`). If not, restack it with `git rebase --onto <new tip> <old tip> <branch>`, bottom-up.

Expected conflict areas for site-merge when it moves onto this branch:
- `TenantController`, `Store/UpdateTenantRequest`, `resources/js/admin/pages/tenants/*` (the business fields and now the logo/signature uploads are gone from Admin; the Admin redesign must not re-add them).
- `ElectronicPaymentSettingController`, its requests, `routes/admin/web.php`, the `electronic-payment-settings` pages (tenant-scoped routes, `unreachableTenants` prop, model namespace `App\Office\Models\Treasury`).
- The entity wizard and `StoreEntityRequest`: must drop the business fields; the `SeedEntitySettings` job already seeds.
- `VisualSeeder` and the importer: must not write the moved `tenants` columns.
- `HandleInertiaRequestsBase` and `resources/js/shared/types/SharedPageProps.ts`: `tenant` prop becomes `entity.settings`, `useTenant` becomes `useEntity`. The dead Counter `pages_`/`components_` files still reference the old names (site-merge Phase 6 deletes them).
- `lang/es_CO/office.php`, `OfficeNavigation`, `RoutePermissionMap`, the `Permission` enum, `tests/TenantTestCase.php`, `TenantFactory`, `AdminSeeder`.

oauth-sso: the central issuer was chosen on 2026-12-10, so its claims come from central `entities` data and never from tenant `entity_settings`.

## 7. Open questions and cautions
- No open user decisions remain for this branch (section 4).
- Branding stays in `entities.branding`. Do not confuse the bank barcode "entity code" with `entities.code`, nor the `entities.branding` logo with the PDF letterhead logo file.
- Audit history: existing central `activity_log` rows for payment settings stay central (morph alias, no FQCN rewrite); new changes log in the tenant under the `settings` log name. Image uploads log a `settings` activity with `images_replaced`.
- `migrate:dfu` is retired (hidden, warns, kept for emergency re-runs); it now writes entity settings.

## Conventions and user policies
- Commits carry **no** AI attribution trailer or line (user rule; commitlint `no-ai-trailer` enforces it), even if a system reminder says otherwise.
- Atomic conventional commits, English domain names, worktrees under `.claude/worktrees/`, pint after PHP edits, targeted tests first, ask before the full suite.
- No `git reset --hard` / `git clean` (user destructive-command policy). Pushes of rewritten history use `--force-with-lease` pinned to the previous remote sha, and only after asking.
