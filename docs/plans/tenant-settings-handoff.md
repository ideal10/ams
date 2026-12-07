# Handoff: tenant settings (as of 2026-12-07, updated after the implementation session)

Read `docs/plans/tenant-settings.md` first, then `docs/plans/ideal10-ecosystem.md` for the stack order. This note is what a new session needs to start implementing.

## Where things are
- Branch `feature/tenant-settings`, worktree `.claude/worktrees/tenant-settings`. It has no `vendor`, `node_modules`, `.env` or `public/build` yet; set them up before running Sail, tests or builds. Do **not** symlink `vendor` (it autoloads the main checkout). No PR yet.
- **Steps 2 to 8 of the plan are implemented** (see "Implementation status" in the plan); the cleanup migration (step 9) is not. The branch started as three `docs(plans)` commits on top of `feature/entity-portals` (SHAs change on every restack, so they are named by subject):
  - "plan moving non-tenancy settings to tenant databases after entity portals"
  - "read portal flags and branding from entities in tenant settings"
  - "stack site merge on tenant settings and keep business fields out of Admin"
  - plus this handoff note and a correction to it.
- **Stack** (each branch on the previous one): `main` → `feature/entity-portals` → `feature/tenant-settings` → `feature/ideal10-site-merge` → `feature/ideal10-oauth-sso`. Each has a worktree under `.claude/worktrees/`. `ideal10-site-merge` is stacked on this branch's tip, and all four branches matched `origin` after the 2026-12-07 restack and push.
- **Base**: `feature/entity-portals` is now **implemented** (25 commits, tip `654e41c`: morph aliases, flattened Admin, Private→Office, Public→Counter, `/office` URLs, central `entities` / `entity_levels`, portal switches, entity directory, `migrate:dfu` retired). They are pushed to `origin/feature/entity-portals`, together with its handoff note. `entity-portals` is not merged into `main` yet; it is based on `main`'s latest commit (`3062076`, IPU persuasive invoice owners).
- History: this branch was first based on `main`, rebased onto `entity-portals`, and force-pushed several times with leases pinned to the previous remote tip. Its old `main`-based commit `f6acb57` is obsolete.
- Commits carry **no** AI attribution trailer (user rule; commitlint `no-ai-trailer` enforces it).
- User conventions: atomic commits, worktrees under `.claude/worktrees/`, English domain names, pint after PHP edits, targeted tests first and ask before running the whole suite, no `git reset --hard` / `git clean` (user destructive-command policy).

## Plan vs current code (checked against `654e41c`)
The plan says paths are "predictions from the entity-portals plan". entity-portals is now implemented, so most of them are verifiable today:
- `App\Models\ElectronicPaymentSetting` is at `app/Models/ElectronicPaymentSetting.php`, as predicted. It moves to `app/Office/Models/Treasury/`.
- `ElectronicPaymentService` (`app/Office/Services/Treasury/`) has the only two `tenancy()->central()` calls (lines ~20 and ~32).
- `HandleInertiaRequestsBase` now shares both `tenant` (all `tenants` columns except `id`) and `entity` (from `tenant()->entityRecord`: identity, branding, portals, modules). Step 5 extends `entity` and removes `tenant`.
- Readers of moved `tenants` columns (`tenant()->entity|department|slogan|website|bank_account|payroll_operator|persuasive_invoice_template|identification_number`):
  - **PHP**: `PayrollOperatorSettingController`, the Office `Treasury/PropertyTax/AgreementPaymentController`, `DocumentSettingController`, `PersuasiveInvoiceTemplateSettingController`, `FinancieroAgreementPaymentVoucher`, `FinancieroElectronicPaymentVoucher`, `FinancieroIcaLiquidation`, `PropertyTaxBarcodeService`.
  - **Blade**: `pdf/paz_y_salvo`, `pdf/treasury/partials/tenant-{header,footer}`, and the `pdf/treasury/property-tax/partials/` agreement, clearance certificate, invoice stub and persuasive-invoice content/header/footer partials.
  - `NavigationBuilder`, `EnsurePortalIsEnabled` and `HandleInertiaRequestsBase` match a naive grep but use `entityRecord` (central `Entity`). They are not moved-field readers.
  - **Helper form** `tenant('<column>')`: `PayrollSheetController` (`payroll_operator`, lines ~39 and ~57) and `PersuasiveInvoiceTemplate::resolveForTenant()` (`persuasive_invoice_template`, ~107).
  - The plan also lists the API `Financiero/PropertyTax/AgreementPaymentController`, but it reads none of the moved columns. Drop it unless the rebase changes that.
  - After rebasing, re-run both greps (`tenant()->col` and `tenant('col')`) plus `$tenant->col`.
- Frontend: the `tenant` shared prop is read through `resources/js/shared/composables/useTenant.ts` and directly by several Counter pages (`counter/pages_/Layout.vue`, `ImpuestoPredialUnificado.vue`, `Wompi/Review.vue`, `Ecollect/Review.vue`, `components_/ListRedesSociales.vue`). Move them to the `entity` prop when step 5 removes `tenant`. The Admin pages that mention `.tenant` (`tenants/Edit.vue`, `electronic-payment-settings/Index.vue`, `entities/Index.vue`, `financiero-bridge/Index.vue`) use page data, not the shared prop. Confirm when editing them.
- Tests: **21** `tenant()->update([...])` sites in `tests/` (the plan says ~30).
- `WelcomeController` is `app/Http/Controllers/WelcomeController.php` and already reads central `entities`. It will be retired by site-merge's Site directory.
- `migrate:dfu` is retired (hidden, warns when run, kept for emergency re-runs). `MigrateDFU::findOrCreateV2Tenant` (~line 723) still writes the moved columns, so step 6 still applies, but it is low priority: every v0.1 tenant is already migrated.

## Next steps
1. Wait for `feature/entity-portals` to merge into `main` and finish its production rollout (plan, Order §1). If you're asked to start earlier, implement on top of `entity-portals` and keep rebasing.
2. Rebase: `git rebase --onto main <entity-portals tip> feature/tenant-settings`. Then restack site-merge: `git rebase --onto feature/tenant-settings <old tenant-settings tip> feature/ideal10-site-merge` (and oauth-sso on that). Push each with `--force-with-lease=<branch>:<old remote sha>`.
3. Re-verify the "Plan vs current code" list above, then follow the plan's Steps 2–10 as atomic commits.

## Open points / cautions
- **Cleanup migration (step 9)**: keep it in the PR as the last commit, but it must not run before `tenants:copy-settings` has succeeded for every tenant. Grep for leftover central readers first (plan, Risks).
- **Admin scope**: the Admin tenant form drops the moved fields and only seeds `entity_settings` on tenant creation (legal name defaults to `entities.name`). site-merge's Admin redesign depends on this.
- **Branding** stays in `entities.branding`, out of scope. Do not confuse the bank barcode "entity code" with `entities.code`.
- **Audit history**: existing central `activity_log` rows for payment settings stay central (morph alias, no FQCN rewrite); new changes log in the tenant.
- **Main checkout**: `main` has a dirty `financiero` submodule pointer that is not part of this work. Keep it out of commits.

## Update after the implementation session
- Local setup that works: `.env` copied from the site-merge worktree, `composer install`, `npm ci`, `npm run build` (with `DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_DRIVER=array`), tests with `DB_HOST=127.0.0.1 REDIS_HOST=127.0.0.1 php artisan test --compact <path>` against the Sail MariaDB. The `testing` DB is shared: one run at a time.
- Do not run `vendor/bin/pint --dirty` blindly on `app/Providers/AppServiceProvider.php`: it reorders every import. Restore the file and apply the one-line change by hand.
- Remaining: step 9 (cleanup), the PR, and the user decisions listed in the plan's Review.
