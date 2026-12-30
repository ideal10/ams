# Plan: move non-tenancy settings from central to tenant DBs (`feature/tenant-settings`)

## Context
Central `tenants` still carries business configuration as plain columns, and `electronic_payment_settings` lives centrally, forcing `tenancy()->central()` hops. `DocumentSetting` established the pattern (single-row tenant table, `current()` helper, `AuditsChanges`, inline-validated controller, one-off import command, factory). Apply it to the rest.

## Order
This branch lands **after `feature/entity-portals`** (see `docs/plans/entity-portals.md`). All names below are post-rename names: `Office` (was `Private`), `Counter` (was `Public`), the Admin code flattened into `app/`, central `entities` (no `entity_portals` table), and the morph map.

It sits on `feature/treasury-transaction-interim-log`, the ledger branch. Read `docs/plans/ideal10-ecosystem.md` for the order, the shared entity model and the stacking rules. site-merge restyles every Admin page into the ideal-10 shell after this lands, so Admin changes here stay functional (current Bootstrap Admin, no redesign).

1. `feature/entity-portals` merges into `main` and its production rollout completes.
2. Rebase this branch onto `main` (`git rebase --onto main <entity-portals tip> feature/tenant-settings`), then re-run the greps listed under "Readers of the moved fields". entity-portals is implemented and this plan was checked against it on 2026-12-07 (see Review), so only drift from `main` needs re-checking.
3. Implement, open the PR and deploy as a separate release. Never combine it with the entity-portals rollout.

Implementation may start before step 1 on top of `feature/entity-portals`: the code commits are then rebased with the rest of the branch. Nothing here depends on entity-portals being deployed, only on it being merged first.

Until step 1, this branch is rebased whenever `feature/entity-portals` is rewritten. After every rewrite of this branch, restack `feature/ideal10-site-merge` on it (`git rebase --onto feature/tenant-settings <old tip> feature/ideal10-site-merge`).

## Branch `feature/tenant-settings`

### Central vs tenant split
entity-portals adds central `entities` (`tenant_id` nullable, `parent_id`, `entity_level_id`, `name`, `slug`, `code`, `is_active`, `is_office_enabled`, `is_counter_enabled`, `branding` JSON), with portal hosts from the tenancy `domains` table and modules as entity-scoped Pennant flags. This is platform identity: the central directory (later the Site directory), Admin and portal routing read it without entering a tenant. Entities without a tenant have no `entity_settings`; everything here applies only to entities with a tenant. This branch moves only what the entity itself owns and uses inside its own portals.

- **Central `entities.name`** is the display name (directory, Admin lists, search). The tenant `entity` column is the legal/letterhead name printed on documents. They can differ; neither is derived from the other.
- **Central directory**: entity-portals already switched `WelcomeController` from the `tenants` columns (`entity`, `department`, `slogan`, `website`) to central `entities`, and site-merge later replaces it with the Site directory. All moved fields are therefore tenant-only, with no central copy.
- **Who edits**: entity staff edit `entity_settings` in Office. Admin only seeds the row when it creates an entity's tenant (legal name defaults to `entities.name`); the Admin tenant form drops the moved fields. site-merge's Admin redesign relies on this and shows no business fields in the entity form.
- **Branding** (logo, colors) stays in `entities.branding` and is out of scope. The letterhead logo and signature images printed on PDFs are tenant storage files (`private/{logo,signature}.{png,jpg}`, read by `TreasuryLogoHelper`/`TreasurySignatureHelper`); they are not branding. Their storage does not move, but their editor does: entity staff upload them on the Office entity settings page instead of the Admin tenant form (user decision 2026-12-10, Review question 3).
- **Pennant/modules**: Office modules and portal switches stay entity-scoped flags and `entities` columns; none of them reads the moved columns.

### Scope (decided)
**Single-row tenant table `entity_settings`** (model `App\Office\Models\EntitySetting`, `current()` returns oldest row or unsaved `new static`, `AuditsChanges`, `$guarded=[]`, factory, morph map alias `entity_setting`): `department`, `entity`, `identification_number`, `identification_type`, `slogan`, `address`, `email`, `website`, `phone_number`, `bank_account`, `payroll_operator`, `persuasive_invoice_template` (keep its controller/route/permissions, swap storage only).
**Multi-row tenant table `electronic_payment_settings`**: `type`, `is_active`, `settings` JSON, softDeletes, no `tenant_id`. The model moves from `app/Models/ElectronicPaymentSetting.php` (where entity-portals put it when flattening Admin) to `app/Office/Models/Treasury/`, keeping its JSON attribute overrides (including `test_mode`, which lives in `settings`), credential-key audit hook and morph alias; the `tenant_id` column and `tenant()` relation are dropped. Because of the morph map, existing `activity_log` rows need no FQCN rewrite. Historical audit rows stay in the central log, and new changes are logged in the tenant.
**Stay central**: `tenants` (`id`, `name`, `is_active`, timestamps, `data`), `domains`, `entities`, `entity_levels`, `admin_users`, `financiero_service_principals`, `personal_access_tokens`, `jobs`, `failed_jobs`, `activity_log`, `features` (Pennant); `data` keys `legacy_database_credentials`, `financiero_api_token`, `v0_1_id`. Do not touch "entity code" (bank barcode code) in `PropertyTaxBarcodeService`/`DocumentSetting`. It is unrelated to `entities.code`.

### Readers of the moved fields (verified against the code on 2026-12-07)
Re-run these greps after every rebase: `tenant()->col`, `tenant('col')`, `$tenant->col`, `tenant.col` in Vue/Blade, plus `getCustomColumns`.
- **PHP**: `PayrollOperatorSettingController` (`Office/Http/Controllers/Api/Financiero/HumanResources/`, Sanctum `payroll:read|write`; it was the only writer before the move, Office staff now edit it too), `PayrollSheetController` (`tenant('payroll_operator')`, two calls), `Treasury/PropertyTax/AgreementPaymentController` (Office only, `bank_account`), `DocumentSettingController` (`tenant_entity`, `tenant_name` page props), `PersuasiveInvoiceTemplateSettingController` (read and write), `PersuasiveInvoiceTemplate::resolveForTenant()`, `FinancieroAgreementPaymentVoucher`, `FinancieroElectronicPaymentVoucher`, `FinancieroIcaLiquidation`, `PropertyTaxBarcodeService`. The API `Financiero/PropertyTax/AgreementPaymentController` reads none of them.
- **Blade**: `pdf/paz_y_salvo`, `pdf/treasury/partials/tenant-{header,footer}`, and under `pdf/treasury/property-tax/partials/` the agreement, clearance-certificate, invoice-stub and persuasive-invoice content/header/footer partials (boxed, coded, ipu variants).
- **Central Admin**: `TenantController::index` searches `tenants.entity` and `tenants.department`; `StoreTenantRequest`/`UpdateTenantRequest` validate them (`department` is `required`); `database/seeders/AdminSeeder` seeds them; `TenantFactory` fakes them; `MigrateDFU::findOrCreateV2Tenant` writes them. `NavigationBuilder`, `EnsurePortalIsEnabled`, `WelcomeController` read the central `Entity`, not these columns.
- **Frontend**: the `tenant` shared prop (`HandleInertiaRequestsBase`) is `$tenant->except(['id'])`. It is read through `shared/composables/useTenant.ts` and the `Tenant` type. Live Counter users: `layouts/Default.vue`, `components/{Navbar,Footer}.vue`, `pages/Home.vue`, `pages/auth/{Login,Register}.vue` (`name` is the only column they read besides the moved ones). Dead code under `counter/pages_` and `components_` still mentions it. Office: `treasury/settings/document-settings/Edit.vue` (props `tenant_entity`, `tenant_name`). Admin pages (`tenants/*`, `entities/Index`, `electronic-payment-settings/Index`, `financiero-bridge/Index`) use page data, not the shared prop.
- **Security finding to fix in this branch**: stancl's `VirtualColumn` decodes `tenants.data` into model attributes, so the shared `tenant` prop also ships `legacy_database_credentials` and `financiero_api_token` to every Inertia page, including the public Counter. Replacing the prop (step 5) removes it; it also whitelists the public fields (see Scope) instead of exposing `bank_account` and `payroll_operator` to citizens.

### Steps (atomic commits in this order)
1. Rebase onto merged `main` and re-run the greps above (see Order).
2. Tenant migrations (`database/migrations/tenant/`, new incremental): create `entity_settings` and `electronic_payment_settings` (no `tenant_id`; `type`, `is_active`, `settings` JSON, softDeletes, timestamps; keep an integer `id`). Also a central migration that makes `tenants.department` nullable, because the Admin form stops sending it before the columns are dropped (step 9).
3. Models + factories (`EntitySetting`, relocated `ElectronicPaymentSetting` without `tenant_id` and `tenant()`), morph map entries. Override `auditLogName()` to `settings` in both: the current match gives `access` to `App\Models\*` and `treasury` to anything under `Treasury`, and the Office audit viewer filters by log name. `TenantTestCase::initializeTenancy()` creates a default `EntitySetting` after `tenancy()->initialize()` so tests keep the old `TenantFactory` defaults (the factory cannot, it runs centrally).
4. Backfill command `tenants:copy-settings {--tenant=*} {--force}` modeled on `ImportPropertyTaxDocumentSettings`: for each tenant (inactive included), initialize tenancy and copy the central `tenants` columns and that tenant's central `electronic_payment_settings` rows into the tenant DB.
   - Idempotent: skip filled values unless `--force`; payment rows are matched by preserved `id`, so the second run changes nothing and the central `activity_log` history (subject = alias + id) still points at the same row ids.
   - Copy soft-deleted rows (`withTrashed`) and original timestamps; report central rows with `tenant_id` null or pointing to a missing tenant instead of dropping them silently.
   - Write without per-field audit noise but log one system activity per tenant.
   - Exit non-zero if any tenant fails; print a per-tenant table. Inactive tenants are always included (Counter/webhooks of an inactive tenant must not lose data when the cleanup runs); the `--all` flag of the first implementation was removed on 2026-12-10 (Review question 6).
5. Switch readers (list above) to `EntitySetting::current()` / local payment settings:
   - PDF views: pass a variable with a `?? new EntitySetting` fallback, like `documentSettings`.
   - Office code: the controllers, services and enum above. `PayrollOperatorSettingController` keeps its Sanctum contract (JSON shape and abilities), only the storage changes. `DocumentSettingController` stops sending `tenant_entity`/`tenant_name`.
   - Shared Inertia props: extend `entity` with a `settings` object and drop `tenant` and `Tenant.ts`. Counter receives only public fields (`entity`, `department`, `slogan`, `identification_number/type`, `address`, `email`, `website`, `phone_number`); Office also gets `bank_account`, `payroll_operator`, `persuasive_invoice_template`. Counter titles use `entity.name`. `useTenant` becomes `useEntity` (or is removed). Guard with a test that no Inertia page exposes `data` keys.
   - Electronic payments: drop `tenancy()->central()` in `ElectronicPaymentService` (two calls) and the `where('tenant_id')` filter; the Wompi/eCollect webhook and agent controllers, `EcollectAgentReference` and the gateway services keep using the model, now local.
6. Writers:
   - New Office `EntitySettingController` modeled on `DocumentSettingController`: edit/update, inline validation, Permission View/Manage + `RoutePermissionMap`, nav entry, `lang/es_CO/office.php`, a Vue page under `resources/js/office`, `office.` route names, Wayfinder regenerate. The persuasive-invoice template keeps its own controller/route. The payroll operator is editable on this page with the API's validation, and the Financiero API keeps writing it too (Review question 4). The page also uploads the PDF logo and signature (Review question 3).
   - Admin tenant create seeds the row through `$tenant->run()` (legal name defaults to the entity name; `Tenant::provisionEntity()` already names the entity from the tenant). Remove the moved fields from `StoreTenantRequest`/`UpdateTenantRequest`, the Admin tenant form and `TenantController::index` search (search `name` and domains only), and from `resources/js/admin` types. The logo and signature uploads leave the Admin form too (Review question 3, answered 2026-12-10).
   - Admin `ElectronicPaymentSettingController` operates inside `$tenant->run()`. The routes become tenant-scoped (`admin/tenants/{tenant}/electronic-payment-settings/{setting}`) because the model no longer lives centrally and route-model binding cannot resolve it. The index aggregates by iterating tenants (the explicit cross-tenant case allowed by `docs/architecture.md`) and carries `tenant_id`/`tenant_name` as response data only.
   - `MigrateDFU::findOrCreateV2Tenant` writes identity and bank details into the tenant DB (low priority: retired command).
7. Tests:
   - Update the 21 `tenant()->update([...])` sites (4 files) to the `EntitySetting` factory; fixtures in about 50 other test files rely on `TenantFactory` defaults and are covered by the `TenantTestCase` default row.
   - Update `TenantFactory`, `ElectronicPaymentSettingTest`, the eCollect/Wompi tests, `PayrollOperatorSettingControllerTest`, `AuditTrailTest` and the persuasive-invoice template tests.
   - New `EntitySettingControllerTest` (edit props, upsert single row, invalid input, permissions), `CopyTenantSettingsTest` (copy, idempotent, `--force`, soft-deleted and orphan rows, per-tenant failure), tenant-scoped payment settings CRUD, the Admin tenant form rejecting the moved fields, a shared-props test (no `data` keys, Counter whitelist), and the central directory rendering without entering tenants.
8. Docs: `docs/data-tenancy-legacy.md` (central vs tenant lists, including the `entities` vs `entity_settings` split), `docs/architecture.md`, `docs/treasury-property-tax.md`, `docs/es/*` mirrors, `docs/refactor-changelog.md`.
9. Cleanup (central, last and separate, deployable later):
   - One commit removes the moved names from `Tenant::getCustomColumns()`, adds the migration that drops the moved `tenants` columns and the central `electronic_payment_settings` table, removes `Tenant::electronicPaymentSettings()` and renames `Tenant::entityRecord()` to `entity()`. They must go together: with the columns still present, dropping the names from `getCustomColumns()` makes stancl fold their stale values into `tenants.data` on the next tenant save.
   - Pre-flight in the migration: refuse to run unless every tenant has an `entity_settings` row (check through `Tenant::run`), so a forgotten backfill fails loudly instead of losing data.
   - The migration is irreversible in data terms; `down()` recreates the columns empty.
10. Pint, targeted tests, push, then open the PR with `gh pr create` against `main` (body: summary, deploy order, test plan; no attribution lines per user rules).

### Production rollout
Starts only after the entity-portals rollout is complete and smoke-tested.
1. Back up the central and all tenant databases.
2. Put the app in maintenance mode, deploy, then `tenants:migrate` → the `copy_central_settings_into_the_tenant_database` migration (replaced the old `tenants:copy-settings` command) (run twice; the second run must change nothing, and every tenant must report success) → `optimize:clear` + `optimize` → `up`. Readers do not fall back to the central columns, and an empty `entity_settings` silently prints blank headers and falls back to the default bank account in `PropertyTaxBarcodeService`, so the window between deploy and copy must not serve traffic.
3. Smoke test: an Office persuasive invoice and paz y salvo PDF, Office entity settings edit, a Counter property-tax lookup and payment start, a Wompi/eCollect test notification, Admin payment settings list, the Financiero payroll operator endpoint, and the central directory.
4. Run the central cleanup migration (step 9) as a later release once a few days of use confirm the new readers. Until then rolling back to the previous release is safe (the central data is untouched), except for settings edited in Office in the meantime; after the cleanup there is no way back without the backups.

No session, URL, webhook or `.env` changes: those all happened in entity-portals.

### Risks
- **Stacked-branch drift**: `feature/entity-portals` is not merged yet. Rebase this branch after each rewrite and re-run the reader greps after every rebase.
- **Leftover central readers**: before step 9, grep the merged code for any remaining reads of the moved `tenants` columns (including Admin search and `MigrateDFU`). The cleanup migration would break them.
- **Empty-settings window** (see rollout step 2) and the **`getCustomColumns()` pollution** of `tenants.data` (step 9).
- Webhooks and Counter pages must have tenancy initialized before reading settings. They are already tenant-routed.
- **Admin payment settings are central today**: the Admin list iterates every tenant database. Keep it to one query per tenant and tolerate a tenant whose DB is unreachable (show it as an error row instead of failing the page).
- **Audit history**: central `activity_log` rows for the moved models stay central and are no longer shown anywhere after the move (the Office viewer reads the tenant log). New changes log in the tenant. Say so in the docs rather than copying rows.
- Credentials stay in JSON `settings` with the existing audit redaction. An `encrypted` cast is out of scope.

### Verification
- `vendor/bin/sail artisan migrate` and `tenants:migrate` on fresh and pre-populated DBs; run the `copy_central_settings_into_the_tenant_database` migration (replaced the old `tenants:copy-settings` command) twice (idempotent).
- `vendor/bin/sail artisan test --compact --filter=` for EntitySetting, CopyTenantSettings, ElectronicPayment, PayrollOperator, PersuasiveInvoice, Ecollect, Wompi and the central directory; then ask whether to run the full suite.
- `vendor/bin/sail bin pint --format agent`, `vendor/bin/sail npm run build`; render a persuasive-invoice PDF and paz y salvo for a migrated tenant.

## Review (2026-12-07)
Checked against the grand plan, `feature/entity-portals` as implemented (tip `654e41c`), `ideal10-site-merge.md` and `ideal10-oauth-sso.md`.

### What changed in this plan
- Order: paths are verified, no longer "predictions"; implementation may start on top of `feature/entity-portals` (rebased later).
- Added the verified "Readers of the moved fields" list (PHP, Blade, central Admin, frontend). Corrections to the earlier list: `PayrollOperatorSettingController` is under `Api/Financiero` and Sanctum-written; the API `AgreementPaymentController` reads none of the fields; `AgreementPaymentController` is Office only; Admin search and `AdminSeeder`/`TenantFactory` also read the columns; the tests have 21 `tenant()->update` sites in 4 files (not ~30), plus fixtures that rely on `TenantFactory` defaults.
- Security finding: the shared `tenant` prop leaks `legacy_database_credentials` and `financiero_api_token` (from `tenants.data`) to every page including the public Counter. Step 5 fixes it with a whitelisted `entity.settings` and a test.
- Data-migration safety: the backfill preserves payment-setting ids and soft-deleted rows, reports orphan rows, and is idempotent; the cleanup migration refuses to run unless every tenant has `entity_settings`; the rollout adds a maintenance window because readers do not fall back to central columns.
- Cleanup hazards: `tenants.department` is NOT NULL (made nullable in step 2, before the Admin form stops sending it), and removing names from `getCustomColumns()` must ship with the column drop or stancl folds stale values into `tenants.data`. `Tenant::entityRecord()` becomes `entity()` in the same commit (roadmap decision log, 2026-12-06).
- Audit: `AuditsChanges::auditLogName()` would map the relocated model to `treasury` (or `access` for `EntitySetting`), so both models override it to `settings`. History stays central and is not copied.
- Admin payment settings: routes must become tenant-scoped (route-model binding cannot resolve a tenant-resident model); the model loses `tenant_id`/`tenant()`.
- Tests: `TenantTestCase` creates the default `EntitySetting`; new tests added for the shared props, orphan rows and the tenant-scoped Admin routes.

### Interaction with the other branches
- **site-merge**: its Admin entity wizard and `StoreEntityRequest` still carry business fields. On restack they keep only the subdomain and AMS-level fields and call the same seeding helper (`EntitySetting` row through `$tenant->run()`). Its `VisualSeeder` and the importer must not write the moved columns. Its re-homed payment settings page must use the tenant-scoped routes above and the tenant name from `tenants.name`.
- **oauth-sso**: claims can read `entity_settings` only with a per-tenant issuer. With the central issuer option in the roadmap, claims must come from central data (`entities`), so do not rely on `entity_settings` for the central issuer.

### Decisions that need the user
Answered by the user on 2026-12-10. Questions 1, 2 and 5 follow the recommendation; questions 3, 4 and 6 were answered the opposite way of the defaults first built, and the code was changed to match:
- **Q1** accepted: maintenance window, no dual-read.
- **Q2** kept: Counter gets the public whitelist only.
- **Q3** changed: the logo and signature uploads move to the Office entity settings page; the Admin tenant form no longer accepts them.
- **Q4** changed: the payroll operator is editable in Office; the Financiero API still writes it with the same contract.
- **Q5** accepted: the step 9 cleanup ships as a separate later release.
- **Q6** changed: the `copy_central_settings_into_the_tenant_database` migration (replaced the old `tenants:copy-settings` command) copies every tenant, inactive included, and `--all` is gone.

The original questions:
1. **Maintenance window vs. dual-read.** Should the rollout use a short maintenance window for migrate + copy (recommended; simplest, no fallback code), or should readers fall back to the central columns until the cleanup release (no downtime, but two code paths and a temporary tenant/central precedence rule)?
2. **Counter exposure.** Should the public Counter receive only the public identity and contact fields, never `bank_account`, `payroll_operator` or `persuasive_invoice_template` (recommended; today all tenant columns are exposed)?
3. **Logo and signature uploads.** Keep them in the Admin tenant form (recommended for this release, they are not part of the moved fields and site-merge restyles Admin anyway), or move them to the Office entity settings page now?
4. **Payroll operator.** Keep it written only by the Financiero API and shown read-only in the Office settings form (recommended), or make Office staff the editor too?
5. **Cleanup release.** Ship the destructive cleanup (step 9) as a separate later release a few days after the rollout (recommended), or in the same PR deployed together?
6. **Inactive tenants.** Copy settings for inactive tenants too, behind `--all` (recommended, so reactivating one never loses data), or active only like `ImportPropertyTaxDocumentSettings`?

### Roadmap edits wanted in `ideal10-ecosystem.md` (edited only on `feature/entity-portals`)
Done: the roadmap on `feature/entity-portals` records the 2026-12-07 and 2026-12-10 decisions. Kept for the record:
- Landing-order table: entity-portals state "implemented, pending rollout"; tenant-settings state "plan, implementation started"; site-merge "Phases 0-4 implemented" is fine.
- Stacking rules: "Plan-only branches (1, 2 and 4)" is outdated; branches 1 and 2 carry code.
- Decisions log: 2026-12-07 tenant-settings review (maintenance-window rollout; Counter shared prop whitelisted; payment settings routes become tenant-scoped; cleanup in a separate release).
- Entity model table: note that central-issuer SSO cannot use `entity_settings`.

## Implementation status (2026-12-10)
Steps 2 to 8 are implemented on this branch on top of `feature/entity-portals`, each as its own commit, and the 2026-12-10 decisions are applied in three more:
- `feat(settings): copy the settings of every tenant, inactive included, in tenants:copy-settings`
- `feat(settings): let entity staff upload the PDF logo and signature in Office`
- `feat(settings): let entity staff edit the payroll operator in Office`

Step 9 (cleanup migration) is a separate later release (Q5). Step 10 (PR) is open.

Deviations from the steps as written:
- The tenant seeding of `entity_settings` is a job in the tenant creation pipeline (`SeedEntitySettings`, after `MigrateDatabase`), not a controller call, because the pipeline is queued in production and the database does not exist yet when the Admin controller returns.
- Office permissions are `authorization.entity_settings.view|manage` (module `authorization`, labelled Administración in the role matrix); only the super admin has them until `office:sync-permissions` runs and a role is granted them. Rollout: run `office:sync-permissions` and grant the permission to the roles that edit entity data.
- The model relocation of `ElectronicPaymentSetting` landed with its readers and the Admin controller in one commit, since the model cannot live in both places.
- Admin routes for existing payment settings are `admin/tenants/{tenant}/electronic-payment-settings/{setting}` (edit, update, destroy); index, create and store keep their URLs and take `tenant_id` in the body.
- Logo and signature uploads: they are part of the entity settings form (one save, POST with a spoofed `PATCH` because PHP drops files from real PATCH bodies), need `authorization.entity_settings.manage`, keep the Admin validation (`png`, `jpg`, `jpeg`) and log one `settings` activity listing the replaced images (`images_replaced`), since a file change touches no audited column. There is no "remove image" action: the Admin form never had one server-side (its button only cleared the picked file). Tenant creation needs nothing: `SeedEntitySettings` never handled images.
- Payroll operator in Office: same rule as the API (`string`, at most 255) but optional, so staff can clear it; `PayrollSheetController` falls back to SOI for an empty or unknown value. The field is free text like the API, with the known formats (SOI, Asopagos, Aportes En Linea) as a hint.
- Dead Counter files (`pages_`, `components_`) still reference the removed `tenant` prop and `useTenant`; they are not imported anywhere and are deleted by site-merge's Phase 6.
