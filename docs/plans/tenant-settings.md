# Plan: move non-tenancy settings from central to tenant DBs (`feature/tenant-settings`)

## Context
Central `tenants` still carries business configuration as plain columns, and `electronic_payment_settings` lives centrally, forcing `tenancy()->central()` hops. `DocumentSetting` established the pattern (single-row tenant table, `current()` helper, `AuditsChanges`, inline-validated controller, one-off import command, factory). Apply it to the rest.

## Order
This branch lands **after `feature/entity-portals`** (see `docs/plans/entity-portals.md`). It is stacked on that branch. All names below are post-rename names: `Office` (was `Private`), `Counter` (was `Public`), the Admin code flattened into `app/`, central `entities` (no `entity_portals` table), and the morph map.

It is the second of four stacked branches: `feature/ideal10-site-merge` is stacked on this branch and `feature/ideal10-oauth-sso` on that one. Read `docs/plans/ideal10-ecosystem.md` for the order, the shared entity model and the stacking rules. site-merge restyles every Admin page into the ideal-10 shell after this lands, so Admin changes here stay functional (current Bootstrap Admin, no redesign).

1. `feature/entity-portals` merges into `main` and its production rollout completes.
2. Rebase this branch onto `main` (`git rebase --onto main <entity-portals tip> feature/tenant-settings`), then re-check every path and line number in this plan against the merged code before implementing. Paths quoted here are predictions from the entity-portals plan, not verified code.
3. Implement, open the PR and deploy as a separate release. Never combine it with the entity-portals rollout.

Until step 1, this branch only carries the plan and is rebased whenever `feature/entity-portals` is rewritten. After every rewrite of this branch, restack `feature/ideal10-site-merge` on it (`git rebase --onto feature/tenant-settings <old tip> feature/ideal10-site-merge`).

## Branch `feature/tenant-settings`

### Central vs tenant split
entity-portals adds central `entities` (`tenant_id` nullable, `parent_id`, `entity_level_id`, `name`, `slug`, `code`, `is_active`, `is_office_enabled`, `is_counter_enabled`, `branding` JSON), with portal hosts from the tenancy `domains` table and modules as entity-scoped Pennant flags. This is platform identity: the central directory (later the Site directory), Admin and portal routing read it without entering a tenant. Entities without a tenant have no `entity_settings`; everything here applies only to entities with a tenant. This branch moves only what the entity itself owns and uses inside its own portals.

- **Central `entities.name`** is the display name (directory, Admin lists, search). The tenant `entity` column is the legal/letterhead name printed on documents. They can differ; neither is derived from the other.
- **Central directory**: entity-portals already switched `WelcomeController` from the `tenants` columns (`entity`, `department`, `slogan`, `website`) to central `entities`, and site-merge later replaces it with the Site directory. All moved fields are therefore tenant-only, with no central copy.
- **Who edits**: entity staff edit `entity_settings` in Office. Admin only seeds the row when it creates an entity's tenant (legal name defaults to `entities.name`); the Admin tenant form drops the moved fields. site-merge's Admin redesign relies on this and shows no business fields in the entity form.
- **Branding** (logo, colors) stays in `entities.branding` and is out of scope.

### Scope (decided)
**Single-row tenant table `entity_settings`** (model `App\Office\Models\EntitySetting`, `current()` returns oldest row or unsaved `new static`, `AuditsChanges`, `$guarded=[]`, factory, morph map alias `entity_setting`): `department`, `entity`, `identification_number`, `identification_type`, `slogan`, `address`, `email`, `website`, `phone_number`, `bank_account`, `payroll_operator`, `persuasive_invoice_template` (keep its controller/route/permissions, swap storage only).
**Multi-row tenant table `electronic_payment_settings`**: `type`, `is_active`, `settings` JSON, softDeletes, no `tenant_id`. The model moves from `app/Models/ElectronicPaymentSetting.php` (where entity-portals put it when flattening Admin) to `app/Office/Models/Treasury/`, keeping its JSON attribute overrides, credential-key audit hook and morph alias. Because of the morph map, existing `activity_log` rows need no FQCN rewrite. Historical audit rows stay in the central log, and new changes are logged in the tenant.
**Stay central**: `tenants` (`id`, `name`, `is_active`, timestamps, `data`), `domains`, `entities`, `entity_levels`, `admin_users`, `financiero_service_principals`, `personal_access_tokens`, `jobs`, `failed_jobs`, `activity_log`, `features` (Pennant); `data` keys `legacy_database_credentials`, `financiero_api_token`, `v0_1_id`. Do not touch "entity code" (bank barcode code) in `PropertyTaxBarcodeService`/`DocumentSetting`. It is unrelated to `entities.code`.

### Steps (atomic commits in this order)
1. Rebase onto merged `main` and re-verify paths (see Order).
2. Tenant migrations (`database/migrations/tenant/`, new incremental): create `entity_settings`, `electronic_payment_settings`.
3. Models + factories (`EntitySetting`, relocated `ElectronicPaymentSetting`), morph map entries.
4. Backfill command `tenants:copy-settings {--tenant=*} {--force}` modeled on `ImportPropertyTaxDocumentSettings`: for each active tenant, initialize tenancy and copy the central `tenants` columns and that tenant's central `electronic_payment_settings` rows into the tenant DB. It must be idempotent (skip filled values unless `--force`) and exit non-zero if any tenant fails.
5. Switch readers to `EntitySetting::current()` / local payment settings:
   - PDF views under `resources/views/pdf/**` (tenant header/footer, paz y salvo, property-tax partials). Pass a variable with a `?? new EntitySetting` fallback, like `documentSettings`.
   - Office code: `PropertyTaxBarcodeService`, both `AgreementPaymentController`s, `FinancieroElectronicPaymentVoucher`, `FinancieroAgreementPaymentVoucher`, `FinancieroIcaLiquidation`, `PayrollSheetController`, `PayrollOperatorSettingController` (read+write), `PersuasiveInvoiceTemplate::resolveForTenant()` and its setting controller.
   - Shared Inertia props: entity-portals adds the current entity to `HandleInertiaRequestsBase`. Extend that prop with the `EntitySetting` fields Office/Counter pages use, and replace the `tenant` prop and `resources/js/shared/types/models/Tenant.ts` with it.
   - Electronic payments: drop `tenancy()->central()` in `ElectronicPaymentService`. The Wompi webhook and eCollect `InvoiceQueryController` / `PaymentNotificationController` (now under `/office/api/...`), `EcollectAgentReference` and the services all query locally.
6. Writers:
   - New Office `EntitySettingController` modeled on `DocumentSettingController`: edit/update, inline validation, Permission View/Manage + `RoutePermissionMap`, nav entry, `lang/es_CO/office.php`, a Vue page under `resources/js/office`, `office.` route names, Wayfinder regenerate.
   - Admin entity/tenant create (flattened `app/Http/Controllers` + `app/Http/Requests`, plus the entity-portals entity CRUD) seeds the row via `$tenant->run()`. Remove the moved fields from the Admin tenant form, its requests and `resources/js/admin` types; Office is the only editor afterwards.
   - Admin `ElectronicPaymentSettingController` and its requests operate inside tenancy `run()` per tenant. The index aggregates by iterating tenants, which is the explicit cross-tenant case allowed by `docs/architecture.md`.
   - Admin lists and search use only `entities.name` / `tenants.name`.
   - `MigrateDFU::findOrCreateV2Tenant` writes identity and bank details into the tenant DB.
7. Tests:
   - Update ~30 `tenant()->update([...])` sites to the `EntitySetting` factory.
   - Update `TenantFactory`, `ElectronicPaymentSettingTest`, the eCollect/Wompi webhook tests, `PayrollOperatorSettingControllerTest` and the persuasive-invoice template tests.
   - New `EntitySettingControllerTest` (edit props, upsert single row, invalid input).
   - New `CopyTenantSettingsTest` (copy, idempotent, `--force`, per-tenant failure).
   - Tenant-scoped payment settings CRUD, the Admin tenant form no longer accepting the moved fields, and the central directory still rendering without entering tenants.
8. Docs: `docs/data-tenancy-legacy.md` (central vs tenant lists, including the `entities` vs `entity_settings` split), `docs/architecture.md`, `docs/treasury-property-tax.md`, `docs/es/*` mirrors, `docs/refactor-changelog.md`.
9. Cleanup migration (central): drop the moved `tenants` columns and central `electronic_payment_settings`, and remove `Tenant::electronicPaymentSettings()` and the custom columns. This is the last, separate commit so it can be deferred until the backfill has run everywhere. Default: keep it in the PR, but call out the deploy order.
10. Pint, targeted tests, push, then open the PR with `gh pr create` against `main` (body: summary, deploy order, test plan; no attribution lines per user rules).

### Production rollout
Starts only after the entity-portals rollout is complete and smoke-tested.
1. Back up the central and all tenant databases.
2. `tenants:migrate` → `tenants:copy-settings` (run twice; the second run must change nothing) → deploy readers/writers → `optimize:clear` + `optimize` → central cleanup migration once every tenant reports success.
3. Smoke test: an Office persuasive invoice and paz y salvo PDF, Office entity settings edit, a Counter property-tax lookup and payment start, a Wompi/eCollect test notification, Admin payment settings list, and the central directory.

No session, URL, webhook or `.env` changes: those all happened in entity-portals.

### Risks
- **Stacked-branch drift**: `feature/entity-portals` is still a plan and may be rewritten. Rebase this branch after each rewrite and treat every path here as provisional until step 1.
- **Leftover central readers**: before step 9, grep the merged code for any remaining `tenants.entity`/`department`/`slogan`/`website` reads (e.g. if `WelcomeController` has not been removed yet). The cleanup migration would break them.
- Webhooks and Counter pages must have tenancy initialized before reading settings. They are already tenant-routed.
- Credentials stay in JSON `settings` with the existing audit redaction. An `encrypted` cast is out of scope.

### Verification
- `vendor/bin/sail artisan migrate` and `tenants:migrate` on fresh and pre-populated DBs; run `tenants:copy-settings` twice (idempotent).
- `vendor/bin/sail artisan test --compact --filter=` for EntitySetting, CopyTenantSettings, ElectronicPayment, PayrollOperator, PersuasiveInvoice, Ecollect, Wompi and the central directory; then ask whether to run the full suite.
- `vendor/bin/sail bin pint --format agent`, `vendor/bin/sail npm run build`; render a persuasive-invoice PDF and paz y salvo for a migrated tenant.
