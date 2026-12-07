# Handoff: tenant settings (as of 2026-12-07, steps 2-8 implemented, nothing pushed beyond the plan commits)

Read `docs/plans/tenant-settings.md` first (the plan, its "Review (2026-12-07)" section with the open questions, and "Implementation status"), then `docs/plans/ideal10-ecosystem.md` for the stack order. This note tells a new session where things are and what to do next.

## 1. Where things are
- Worktree `.claude/worktrees/tenant-settings`, branch `feature/tenant-settings`. It carries its own `vendor`, `node_modules`, `.env` and `public/build`. Do **not** symlink `vendor` (it autoloads the main checkout).
- The branch is 14 local commits on top of `origin/feature/tenant-settings` (`fefa05c3`), based on `feature/entity-portals`. No PR yet.
- Backup branches (local): `backup/tenant-settings-old` (the pre-implementation plan-only branch) and `backup/tenant-settings-pre-restack`. Do not delete them without asking.
- Running tests (host PHP, against the Sail MariaDB/Valkey):
  `DB_HOST=127.0.0.1 REDIS_HOST=127.0.0.1 php artisan test --compact <path>`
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
- `docs(plans): record the tenant settings implementation status`
- `test(settings): start the EntitySetting model tests from an empty table`
- (plus the earlier `docs(plans)` review commit and this handoff)

**Step 9 is NOT done**: the destructive cleanup migration (drop the moved `tenants` columns and the central `electronic_payment_settings`). It must, in the SAME commit: rename `Tenant::entityRecord()` to `entity()`, remove the moved names from `getCustomColumns()` (otherwise stancl folds stale values into `tenants.data`), and carry a pre-flight that refuses to run unless every tenant has `entity_settings`. Step 10 (PR) is also open.

## 3. Verification status
- Green: Admin suite (95), Counter (57), PDF/voucher/settings groups, Ecollect/ElectronicPayment/Audit (172), `MigrateDFUCommandTest` (80), and the new tests.
- `tests/Office/Unit`: 313 passed, with `FailRunningJobOnFatalErrorTest` failing. Not verified on the base branch; it spawns a subprocess, so it is likely environmental. First step: run it on `feature/entity-portals`' base to classify it.
- `npm run build` passes. `vue-tsc` reports 217 errors (was ~220 before). Pint is clean.
- NOT run: the full suite and the Office-wide feature tests.

## 4. Decisions awaiting the user (not answered yet; nothing here is approved)
Full wording is in the plan's "Review (2026-12-07)" > "Decisions that need the user".

| # | Question | Recommendation / current state |
|---|----------|--------------------------------|
| 1 | Rollout: maintenance window vs dual-read | Recommend maintenance window (not implemented as code; it is an ops choice) |
| 2 | Counter gets public fields only | Implemented (whitelist) |
| 3 | Logo/signature uploads stay in the Admin form | Implemented |
| 4 | Payroll operator written only by the Financiero API, read-only in Office | Implemented |
| 5 | Cleanup migration in a separate later release | Recommended; step 9 not written |
| 6 | Inactive tenants copied behind `--all` | Implemented |

Items 2, 3, 4 and 6 are cheap to flip if the answer differs.

## 5. Rollout notes
Deploy order: `tenants:migrate`, then `tenants:copy-settings` (run it twice; it is idempotent and the second run should report nothing to do), then `office:sync-permissions`. Grant `authorization.entity_settings.view|manage` to the roles that edit entity data: only the super admin has them by default. Readers do not fall back to central columns, hence the maintenance-window recommendation.

## 6. Stack state and restack
Stack: `main` -> `feature/entity-portals` (implemented, on origin at `fcb5d681` or later) -> `feature/tenant-settings` (this branch) -> `feature/ideal10-site-merge` -> `feature/ideal10-oauth-sso`.

`site-merge` is still stacked on the OLD tenant-settings tip, and `oauth-sso` on site-merge. Neither has been restacked on the new commits. Do it bottom-up after the user answers the decisions, and ask first:
`git rebase --onto <new tip> <old tip> <branch>` then `git push --force-with-lease=<branch>:<old remote sha>`.

Expected conflict areas for site-merge:
- `TenantController`, `Store/UpdateTenantRequest`, `resources/js/admin/pages/tenants/*`.
- `ElectronicPaymentSettingController`, its requests, `routes/admin/web.php`, the `electronic-payment-settings` pages (tenant-scoped routes, `unreachableTenants` prop, model namespace `App\Office\Models\Treasury`).
- The entity wizard and `StoreEntityRequest`: must drop the business fields; the `SeedEntitySettings` job already seeds.
- `VisualSeeder` and the importer: must not write the moved `tenants` columns.
- `HandleInertiaRequestsBase` and `resources/js/shared/types/SharedPageProps.ts`: `tenant` prop becomes `entity.settings`, `useTenant` becomes `useEntity`. The dead Counter `pages_`/`components_` files still reference the old names (site-merge Phase 6 deletes them).
- `lang/es_CO/office.php`, `OfficeNavigation`, `RoutePermissionMap`, the `Permission` enum, `tests/TenantTestCase.php`, `TenantFactory`, `AdminSeeder`.

oauth-sso: only the claims source matters if a central OIDC issuer is chosen. A central issuer cannot read tenant `entity_settings`; claims must come from central `entities` data.

## 7. Pending roadmap edits for `docs/plans/ideal10-ecosystem.md`
That file is edited ONLY on `feature/entity-portals`; do not edit it here. Wanted edits:
- Landing-order table: entity-portals "implemented, pending rollout"; tenant-settings "implementation in progress, steps 2-8 done".
- Stacking rules: the line "Plan-only branches (1, 2 and 4)" is outdated.
- Decisions log, 2026-12-07 entry (tenant-settings review): maintenance-window rollout, Counter prop whitelist, tenant-scoped payment routes, cleanup as a separate release, the shared `tenant` prop leak.
- Entity model table: note that a central OIDC issuer cannot use `entity_settings`.

## 8. Open questions and cautions
- The review questions are in `docs/plans/tenant-settings.md`, section "Review (2026-12-07)"; see section 4 above for the table.
- Branding stays in `entities.branding`. Do not confuse the bank barcode "entity code" with `entities.code`.
- Audit history: existing central `activity_log` rows for payment settings stay central (morph alias, no FQCN rewrite); new changes log in the tenant under the `settings` log name.
- `migrate:dfu` is retired (hidden, warns, kept for emergency re-runs); it now writes entity settings.

## Conventions and user policies
- Commits carry **no** AI attribution trailer or line (user rule; commitlint `no-ai-trailer` enforces it), even if a system reminder says otherwise.
- Atomic conventional commits, English domain names, worktrees under `.claude/worktrees/`, pint after PHP edits, targeted tests first, ask before the full suite.
- No `git reset --hard` / `git clean` (user destructive-command policy). Pushes of rewritten history use `--force-with-lease` pinned to the previous remote sha, and only after asking.
