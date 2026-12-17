# ICA tax: research snapshot

> Snapshot of 2026-12-17. Where its recommendations differ from [ica-tax.md](ica-tax.md), that plan wins.

# Part 1. PropertyTax template and inventory


I ran read-only commands only: no tests, artisan commands or HTTP calls. Claims are **verified** by reading code or git unless marked **[inferred]**. The `laravel-boost` MCP failed to connect, so schema facts come from migration files.

### 0. Settle these before planning

**1. An ICA module already exists on `feature/ica-tax`.** It is unmerged: 33 commits ahead of `main`, 61 behind, last commit 2026-11-26, 94 files, about 6,300 lines. I read its plan (first ~330 lines), schema, routes, command headers and part of its calculators. I have not reviewed its correctness.
- **Plan:** `git show feature/ica-tax:docs/ica-tax-implementation-plan.md`
- **Built:**
  - `ICATax` calculators, plus `ICATaxCalculationService`
  - Models `Concept`, `EconomicActivity`, `Sanction`, `Declaration`, `DeclarationTaxableBase`, `DeclarationActivityDetail`, `DeclarationSanction`
  - Settings CRUD, declarations (index/create/store/show), `FinancieroTaxpayer` with a taxpayer picker
  - Navigation, permissions, audit and tests
  - Commands `treasury:import-ica-catalogs`, `treasury:import-ica-declarations`, `treasury:reconcile-ica-declarations`
- **Not in its file list:** PDFs, invoices, numbering, agreements, public portal, Financiero bridge API, withholdings model, payment integration.
- **Its design decisions:**
  - No local taxpayer model; `terceros` is read live.
  - Fork `Concept` instead of generalizing it.
  - Share `ElectronicPayment`, and generalize `PaymentReceipt` and `PaymentReconciliationService`.
- **Merge problems:**
  - A trial merge conflicts in `lang/es_CO/private.php` and `FinancieroTreasuryParameters.php` (deleted on `main`, modified on the branch).
  - It edits the baseline tenant migration, which project rules forbid. Deployed tenants would not get the tables **[inferred]**; move them to an incremental migration.
- **Schema gaps:** no `created_by`, consecutive, due date, paid or filed state on `ica_tax_declarations`. `ica_tax_concepts.value` is decimal(8,2), while activity rates are (8,3).

**2. A portal rename is pending.** `feature/entity-portals` (45 ahead, 7 behind) starts a stack of four: then `tenant-settings`, `ideal10-site-merge`, `ideal10-oauth-sso`.
- `App\Private` becomes `App\Office`, `App\Public` becomes `App\Counter`, and `/private` becomes `/office`. Route names, guards and user tables change too.
- Polymorphic types become morph-map aliases, and Office modules become Pennant features scoped to an entity.
- `tenant-settings` moves entity and payment settings into the tenant DB. `site-merge` replaces Bootstrap with Tailwind.
- `migrate:dfu` is retired there, and `dfu:` becomes the namespace for Financiero-to-AMS tools.
- The checked-out `financiero` submodule already calls `/office`, while AMS `main` serves `/private`. `git submodule status` shows it is not at the commit AMS pins.

**3. A debt ledger is pending.** `feature/treasury-transaction-interim-log` adds `TaxpayerAccount`, `Transaction`, `TransactionLine`, a `TaxType` enum, payment imputation and a Financiero posting outbox. This is the likely home for ICA balances and partial payments **[inferred]**.

All paths below are for `main`.

### 1. Calculation engine

**Models**, in `app/Private/Models/Treasury/PropertyTax/` (tables `property_tax_*`):

| Model | Role |
|---|---|
| `Statute` | Year/month window, administrative charge, interest start, rounding, backlog flag |
| `Concept` | String `type`, `min_value`, incentive/interest flags, optional parent |
| `ConceptRate` | `value`, `divisor`, optional window, many-to-many filters |
| `ConceptRateFilter` | `type` enum + JSON `values` |
| `ConceptCap` | `type`, `values`, `priority` |
| `IncentiveDiscount`, `InterestDiscount` | Percentage by period |

**Tenant-wide**, in `app/Private/Models/Treasury/`: `InterestRate`, `FiscalUnit`, `FiscalUnitRange`, `FiscalUnitValue` (suits UVT/SMMLV).

**Calculators**, in `app/Private/Calculators/Treasury/PropertyTax/`:
- `PropertyTaxCalculator` (chain of years), `FiscalYearAssessmentCalculator` (sums), `AssessmentDetailCalculator`, `LateInterestCalculator`, `CalculationContext`, and two result objects.
- Detail order: base × value ÷ divisor, round to thousands, caps by priority, incentive discount, minimum value, interest, interest discount, total.
- Late interest is simple daily interest, ceiled to the peso.

**Services**, in `app/Private/Services/Treasury/`:
- `PropertyTaxCalculationService`: `calculate()`, `calculateAndPersist()`
- `PropertyTaxCalculationContextResolver`: rejects several applicable rates of one type; interest and incentive are mutually exclusive
- `PropertyTaxDueDateResolver`
- `PropertyTaxStatuteOfLimitations` (5 years)
- `PropertyTaxCalculationInspector`, shown by `CalculationDebugController` and `CalculationDebug.vue` only when `app.debug` is on

**Adding a filter or cap:**
1. Enum case in `app/Private/Enums/Treasury/PropertyTax/` (`ConceptRateFilterType`, `ConceptCapType`), with label and callable maps through `HasEnumMaps`.
2. Static method in `app/Private/Callables/Treasury/PropertyTax/`:
   - Filter: `(array $values, PropertyRecord $record): bool` (filters are ANDed)
   - Cap: `(Money &$value, array $values, Concept, CalculationContext): bool`
3. The model casts `type` to the enum and `values` to array.
4. Controller `TYPE_LABELS` and `formData()`, plus `HasPropertyTaxLookups`.
5. A `v-if` branch in Create/Edit, and the TS enum in `resources/js/private/types/treasury/settings/`.

**Reusable [inferred]:** interest rates, fiscal units, late-interest arithmetic, money helpers, scopes, and the statute/concept/rate structure.

**Property-coupled:**
- `CalculationContext` is typed to `PropertyRecord`, and the base is hard-coded to `appraisal_value`.
- All filters and the legal caps are property-specific.
- Settlement lives on `PropertyRecord`.
- `Assessment` has hard-coded concept accessors.

**Missing on `main`:** activities (CIIU), self-declaration, withholdings, advances, sanctions, multiple bases.

**Possible defect [inferred]:** `ConceptRateFilterController::debug()` calls `ConceptRateFilterType::from()` on a value already cast to the enum.

### 2. Document lifecycle

**Generator:** `app/Private/Services/Treasury/PropertyTaxDocumentGenerationService.php`. Exemption and forgiveness use `PropertyTaxSettlementDocumentService` and `PropertyRecordSettlementService` in the same directory.

- **Links:** documents reach assessments through the `property_tax_assessments_documents` morph pivot.
- **Numbering:** `app/Traits/HasConsecutive.php` locks rows, counts trashed ones and needs a transaction. Invoice and AuthorizedInvoice share a series (`app/Private/Support/Treasury/PropertyTax/InvoiceSeries.php`); Agreement has its own.
- **Status:** derived, not an enum.
  - Invoices: `paid_at`, `deleted_at` (annulled), `due_date`
  - Agreement: `annulled_at`, `paid_at`
  - AgreementPayment and PaymentReceipt: `reversed_at`
  - `treasury:annul-expired-invoices` runs daily at 00:30
- **Accounting fields:**
  - AgreementPayment: `payment_method`, `bank_account`, `paid_on`, `financiero_receipt_ids`, `financiero_synced_at`, `financiero_sync_error`
  - Exemption/Forgiveness: voucher number and sync fields
  - PaymentReceipt: `financiero_receipt_number`
- **PDFs:** `resources/views/pdf/treasury/property-tax/`, with shared partials in `resources/views/pdf/treasury/partials/`, rendered by dompdf. `PdfViewToWordExportService` exports Word.
- **Barcode:** `PropertyTaxBarcodeService` builds GS1-128. `fromCodes()` accepts a service code, so ICA's `02` fits.
- **`DocumentSetting`:** single row with treasurer, signers, legal texts, persuasive mode and barcode codes.
- **Mass runs:** `PersuasiveInvoiceGeneration`, `MassAccountStatementGeneration`, with jobs in `app/Private/Jobs/Treasury/`.
- **Notifications:** a view over persuasive invoices, not a separate model.

`main` has no debt ledger, partial payments or credit balances (`docs/gaps.md` §12).

### 3. Payments

- **`app/Private/Models/Treasury/ElectronicPayment.php`:**
  - Nullable `payable` morph; `service_data` JSON is the transaction log.
  - `updateStatus()` locks, reconciles, queues `PostElectronicPaymentVoucher` and broadcasts.
  - Leaving SUCCEEDED does not reverse the voucher.
- **Gateways:** the `ElectronicPaymentGateway` interface, implemented for eCollect and Wompi.
- **Credentials:** central, in `app/Admin/Models/ElectronicPaymentSetting.php`. Service codes: `01` predial, `02` ICA, `03` other, `04` agreement installment.
- **`PaymentReconciliationService`:** works for any payable with `paid_at`. Only payables with `assessments()` settle property records.

**ICA flow today** (inbound eCollect only, no UI):
1. `POST /private/api/v1/ecollect/invoices/query` goes to `InvoiceQueryController`. It is unauthenticated by design and throttled.
2. `EcollectAgentReference` resolves kind `ica`. `EcollectAgentIcaLookupService` calls `FinancieroIcaLiquidation::pending()`, which calls `GET /ica-pending-liquidations`. The reference is [taxpayer id, liquidation number, installment].
3. `POST /private/api/v1/ecollect/payments` goes to `PaymentNotificationController`. It checks the amount, saves an `IcaPayment` and marks it SUCCEEDED.
4. The queued job calls `POST /ica-electronic-payment-voucher` and stores `financiero_receipt_id`.

**Key files:**
- `app/Private/Models/Treasury/IcaPayment.php`
- `database/migrations/tenant/2026_10_14_053909_create_ica_payments_table.php` (unique by liquidation and installment)
- `financiero/api/ica-pending-liquidations.php`
- `financiero/api/ica-electronic-payment-voucher.php`
- `financiero/Modelos/Tesoreria/Industria/ContabilidadIcaShared.php`

**Limits documented in gaps.md:**
- No due date (year end is used), interest recompute or partial payments.
- Endpoints never exercised over HTTP against a real tenant.
- Annulling an ICA receipt does not decrement `pagos`.

### 4. Public portal

- **Routes:** `routes/public/web.php`. Predial search, detail, pay, payment status and PDFs, plus notifications and help. `/industria-comercio` is commented out.
- **Controllers:** `app/Public/Http/Controllers/Page/`
- **Access:** fully anonymous. I saw no captcha or route throttle. Search deliberately excludes owner data.
- **PII:** masking must be called explicitly (`app/Services/PiiRedactor.php`).
- **`PublicUser`:** holds identification type and number, with register/login/logout only. There are no email verification or reset routes and no link to taxpayers. Online ICA filing therefore needs identity work **[inferred]**.
- **Payment entry:** `ElectronicPaymentController::initiate` is typed to `Property`.
- **UI:** pages in `resources/js/public/pages/`, tokens in `resources/css/public.scss`. `Home.vue` already lists "Industria y Comercio" as "Próximamente". `pages_/` holds quarantined v0.1 ICA mock-ups.
- **Pennant:** installed but unused on `main`. Per-tenant switches are tenant columns, `DocumentSetting` and `ElectronicPaymentSetting`.

### 5. Private UI

- **Routes:** `routes/private/web/treasury.php`. Settings live under `property_tax/settings/*`.
- **Navigation:** `app/Private/Navigation/PrivateNavigation.php`; labels in `lang/es_CO/private.php`.
- **Permissions:**
  - `app/Private/Enums/Authorization/Permission.php` (`module.resource.action`) and `RoleName.php`
  - `app/Private/Authorization/RoutePermissionMap.php` (unmapped named routes are denied)
  - Run `private:sync-permissions` after adding any
- **Audit:** each model uses `app/Models/Concerns/AuditsChanges.php` or is excluded in `AuditCoverageTest`.
- **Components**, under `resources/js/private/`: `ResourceTable`, `ResourceFilters`, `useTableState`, `FormPage`, `FormSection`, `FormField`, `StatusBadge`, `ActiveToggle`, `ConfirmAction`, `RowActions`.
- **Settings pattern:** controller with `INERTIA_PREFIX`/`ROUTE_PREFIX`, Index/Create/Edit pages, TS type, `private.success` flash.

### 6. DFU and import commands

All are in `app/Console/Commands/`. `main` has no `dfu:` prefix and no justfile recipe; use `just artisan ...`.

| Command | Source | Behaviour |
|---|---|---|
| `migrate:dfu` | **AMS v0.1** DBs; its legacy-exemptions section reads Financiero | Upserts by natural key, one transaction per section, 6-hour lock, `dfu_migration_log` with `run_id`, exits 0/1/2 |
| `migrate:dfu-property-tax-agreements` | **Financiero** | Mostly keyed by consecutive; needs properties migrated; does not require `--tenant` |
| `treasury:import-document-settings {--tenant=*} {--force}` | **Financiero**, via `legacyDatabase()` | Keeps existing values unless forced |

**`migrate:dfu` options:** `--source-db --source-host --source-port --source-user --source-password --source-driver --central-db --source-db-prefix --dry-run --batch-size --only-v1-tenant --tenant --remigrate --remigrate-all --json --force --continue-on-error --copy-legacy-credentials`

**Agreements options:** `--source-db --source-host --source-port --source-user --source-password --source-driver --dry-run --batch-size --tenant`

**Sequence [order after step 1 inferred]:** `migrate:dfu` dry run, real run, log review; then agreements; then document settings.

**On `feature/ica-tax`:** catalogs, declarations, then reconcile, all reading Financiero.
- The declarations import is idempotent by `legacy_declaration_id`, logs to `ica_declaration_import_log`, and adds `--from-year`, `--to-year` and `--batch-size`.
- Reconcile exits 1 on mismatch.
- In catalogs and reconcile, `--tenant` is optional. I recommend requiring it, adding a lock and `run_id`, and naming them `dfu:ica-*` if the portal stack lands first **[inferred]**.
- Its docs call `legacyDatabase()` dead code, yet `main`'s document-settings import uses it.

### 7. Financiero bridge

- **Inbound:** `routes/private/api.php`, prefix `/private/api/financiero`, Sanctum guard `financiero_service`.
  - Abilities: `property-tax:read|write`, `payroll:read|write`, `embed-login:write`
  - ICA needs new abilities in `app/Private/Services/Financiero/MintFinancieroServiceToken.php` **[inferred]**
- **Outbound:** `FinancieroApiClient` in that directory, with wrappers in `Treasury/`.
- **Accounting:** Financiero always books it. AMS queues the vouchers and stores the returned ids.
- **Taxpayers:** `financiero/api/terceros.php` and `terceros-search.php` exist, reserved for ICA and unused on `main`.

**How predial pages were repointed** (submodule checkout):
1. **Hosted module:** `financiero/ams-treasury.php` serves `/ams-treasury/<AMS path>` through `financiero/ams/Modules.php`. Add ICA there, not one page per route. This replaced the earlier `teso-ams-*.php` embed pages.
2. **Retired pages:** old screens call `RetiredScreen::blockPage('AMS Predial > ...')`, for example `teso-predial.php`, `teso-autorizapredial.php`, `teso-prescripciones.php`.
3. **Pages kept in Financiero that call AMS:** `teso-recibocaja.php` (cash desk), `teso-causacionpredial.php`, `teso-exogena1476*.php`.

**ICA pages to handle**, in `financiero/`:
- `teso-menuIndustriaComercio.php`, `teso-industria.php`, `teso-buscaindustria.php`, `teso-industriaver.php`, `teso-industria_historial.php`, `teso-pdfindustria.php`
- `teso-baseindustria.php`, `teso-buscabaseindustria.php`, `teso-editarbaseindustria.php`
- `teso-inscripcionIndustria*.php`, `teso-ingresosIca.php`, `cont-reflejarRetencionIca.php`, `presu-reflejarrecibosmasivoica.php`

The branch's plan estimates 65 affected files.

### 8. Reusable tenant data

- **No model on `main`** for third parties, taxpayers, municipalities (DANE), bank accounts or CIIU activities.
- `PropertyOwner` is per property and year, so it is unsuitable as a taxpayer **[inferred]**.
- **Available:** `app/Enums/IdType.php`, `PrivateUser`, `PublicUser`, central `tenants` (entity data, `bank_account`), `FinancieroBankAccounts`.
- **Financiero sources:** `tesoindustria` with `_det`, `_gra`, `_ciiu`, `_san`; `codigosciiu`; `tesoestablecimiento`; `tesoestablecimientociiu`; `tesorepresentantelegal`; `tesoindustriaretenciones_cab`.
- **Registration:** establishments and legal representatives are not modelled on the ICA branch.

### 9. Tests and migration rules

- **Base:** `tests/TenantTestCase.php` uses one tenant DB per process, truncated between tests. Do not use `RefreshDatabase`.
- **Templates**, in `tests/Private/`:
  - `Unit/TreasuryCalculationTest.php`, `Unit/PropertyTaxDocumentGenerationTest.php`, `Unit/PropertyModelContractTest.php`
  - `Feature/*ControllerTest.php`, `Feature/Api/Financiero/`, `Feature/Api/Ecollect/`, `Feature/Concerns/MakesBillableProperty.php`
- **Coverage tests that fail on omissions:** `RoutePermissionCoverageTest`, `AuditCoverageTest`, `FrontendPermissionNamesTest`.
- **Run:** `php artisan test --compact --parallel`
- **Migrations:** never edit the two `2026_06_02_000000_create_*_schema_tables.php` baselines; add incremental ones in `database/migrations/tenant/`.
- **Conventions:** money decimal(29,2), ULID keys, ULID `created_by`, explicit table names, English code, Spanish UI.

### Decisions the plan needs

1. Continue `feature/ica-tax` or rebuild. I recommend salvaging it: rebase, move its tables to an incremental migration, then review the calculator against `teso-industria.php`.
2. Build on `main` names or on `Office`/`Counter`. This affects every path, the CSS framework and command names.
3. Whether ICA waits for the ledger branch to handle credit balances and partial payments.
4. How citizens prove identity before filing online.
# Part 2. Foundations for an ICA module with a public portal


**The main finding:** `feature/ica-tax` already has a substantial staff-side ICA module. It has no public portal, payments, PDFs or withholding. The portal, identity and settings foundations are in the unmerged entity-portals → site-merge stack.

Everything is verified by reading git unless marked *(inferred)*. I ran no tests.

### Stack order and size (vs `main` f8156a52)

The four-branch stack is linear. The other branches are independent, each cut from `main`.

| Branch | Ahead/behind | Cumulative diff |
|---|---|---|
| 1. `feature/entity-portals` | 45/7 | 964 files, +11.6k/−7.2k |
| 2. `feature/tenant-settings` | 70/7 | 998 files |
| 3. `feature/ideal10-site-merge` | 160/7 | 1,703 files, +46.7k |
| 4. `feature/ideal10-oauth-sso` | 164/7 | 1,704 files; plan only, no app code over site-merge |
| `feature/ica-tax` | 33/61 | 94 files, +6.3k |
| `feature/treasury-transaction-interim-log` | 8/23 | 83 files, +5.5k |
| `origin/feature/pdf-document-restyle` | 15/23 | 43 files, +2.1k/−1.5k |
| `origin/feat/property-data-health` | 7/12 | 64 files, +5.8k |

### What each branch introduces

**entity-portals**
- **Renames:** `app/Private` → `app/Office`, `app/Public` → `app/Counter` (citizens), and `app/Admin` flattened into `app/`. Routes, JS, guards, tables and tests follow.
- **URLs:** Office is at `/office`; Counter has no prefix on tenant domains.
- **Entities:** central `entities` and `entity_levels` (`app/Models/Entity.php`), with `is_counter_enabled` and `branding`.
- **Gating:** `app/Enums/Portal.php` and `app/Http/Middleware/EnsurePortalIsEnabled.php` (404 when off). `app/Enums/OfficeModule.php` has Pennant flags for Treasury and HR only, so there is no per-tax or Counter module flag.
- **Morph aliases:** new ICA models need them.

**tenant-settings**
- `app/Office/Models/EntitySetting.php` is a single row per tenant. `PUBLIC_ATTRIBUTES` limits what Counter sees.
- `electronic_payment_settings` moves into the tenant database.
- The shared Inertia `tenant` prop is replaced by `entity.settings`, because it leaked secrets.

**site-merge**
- Adds the marketing Site, a new Admin, `entities.subdomain` and the Tailwind foundation.
- Counter is still Bootstrap (`resources/css/counter.scss`). Phase 6, which moves Office and Counter to Tailwind, has only started on Office. New ICA Counter pages built now would need converting *(inferred)*.
- Branding is logo-first; colour pickers are deferred.

**oauth-sso**
- Plans a central OIDC issuer for **entity staff only**. Citizens stay in tenant `counter_users`.

**interim-log**
- `taxpayer_accounts` is unique on identification and tax type. `TaxType::ICA`, `LedgerConcept::ICA` and `ICA_INTEREST` already exist in `app/Private/Enums/Treasury/Ledger/`.
- There are no ICA concepts for avisos, ICA sanctions or withholding. `FIRE_DEPARTMENT` exists as a shared name.
- It also adds `TreasuryLedger`, `ImputationAllocator` (ET art. 804) and a retryable Financiero posting log.

**pdf-document-restyle**
- A reusable document kit: `resources/views/pdf/document/{header,footer,liquidation-table,signatures,styles}.blade.php` and `app/Services/Pdf/{DocumentIssuer,DocumentDate}.php`.
- It also adds a public clearance-certificate download.

**property-data-health**
- Admin property repair tooling. Not relevant to ICA.

### Existing public portal (as of site-merge)

- **Shell:** `resources/js/counter/layouts/Default.vue`, with `Navbar` and `Footer` in `counter/components/`.
- **Routes:** `routes/counter/web.php`. An `/industria-comercio` route is commented out. `Home.vue` has an ICA card, and Help lists ICA as `available: false`.
- **Payment pattern to copy:** `app/Counter/Http/Controllers/Page/ElectronicPaymentController.php`. It is tied to `Property`.
- **Accounts:** `CounterUser` has identification fields and implements `MustVerifyEmail`, and register, login and logout work. I found no Counter routes for email verification, password reset or profile, and no `auth:counter` route.
- **Identity gap:** identification is optional and self-declared. Nothing links an account to a taxpayer or a legal representative, so filing needs new identity work *(inferred)*.

### What `feature/ica-tax` contains

- **Built:** catalogs, declarations, calculators, staff pages, permissions, navigation, and import and reconcile commands.
- **Taxpayers:** read live from Financiero `terceros` through `FinancieroTaxpayer`. The plan deliberately has no local taxpayer model.
- **Not built, per `docs/ica-tax-implementation-plan.md`:** withholding, payment integration, vouchers and cutover. The plan doesn't mention a portal.

`main` separately supports eCollect payment of Financiero-owned ICA liquidations (`IcaPayment`, `FinancieroIcaLiquidation`, `EcollectAgentIcaLookupService`). Moving declarations into AMS must reconcile these two sources *(inferred)*.

### Overlaps and likely conflicts with `feature/ica-tax`

Plain name-only intersections understate the stack overlap because of the renames: 5 files, or 18 with `--no-renames`.

- **`main`:** 7 shared files. A textual merge check shows one conflict, in `lang/es_CO/private.php`.
- **interim-log:** 6 shared files: `RoutePermissionMap.php`, `Permission.php`, `PrivateNavigation.php`, `lang/es_CO/private.php`, `routes/private/web/treasury.php` and `AuditCoverageTest.php`. The check shows conflicts in the lang file and `AuditCoverageTest.php`.
- **entity-portals and everything above it:** the same shared files plus the PropertyTax `Concept` and `Assessment` models, now moved. New ICA files under `app/Private` and `resources/js/private` will need moving and their namespaces rewriting, even where git reports no conflict *(inferred)*.
- **pdf-restyle, property-data-health:** none.

**Migration risk:** ICA adds its seven tables by editing the baseline `database/migrations/tenant/2026_06_02_000000_create_tenant_schema_tables.php`. Tenants that already ran it won't get them *(inferred)*. Use a new incremental migration.

**Conflicts between the other branches:**
- **PDF vs tenant-settings:** they share 7 Blade files, some deleted by the restyle. `DocumentIssuer` reads NIT, address and other fields from `tenant()`, which tenant-settings moves to `EntitySetting`, so it must be repointed.
- **Interim-log vs entity-portals:** 35 shared paths. Its migration has a foreign key to `private_users`, which entity-portals renames, so migration order and the table name need checking *(inferred)*.

### Docs on direction

- `docs/plans/ideal10-ecosystem.md` (stack branches) is the key document. It covers landing order, identity owners and the rule that each stack branch is its own release.
- `docs/plans/treasury-transaction-interim-log.md` explicitly designs the ledger to extend to ICA.
- I found no plan for citizen ICA filing or for verified or central citizen accounts. I keyword-searched `docs/` on `main` and `docs/plans` on the stack branches, and did not read every plan in full.

### Suggested base *(inferred)*

1. Build on the Office/Counter names, at minimum on top of entity-portals and preferably tenant-settings.
2. Port `feature/ica-tax` onto that base instead of starting over.
3. Use the ledger and PDF kit once they are rebased.
4. Treat citizen identity as new scope, since oauth-sso won't provide it.