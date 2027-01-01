# Refactor Changelog — v0.1 → v0.2

This document records significant structural decisions and feature migrations
made during the 0.2 refactor of AMS. It is intentionally historical — it
explains what changed and why, not the current state of every file. For the
current snapshot, see `current-state.md`. For outstanding implementation gaps,
see `gaps.md`.

---

## Application Bootstrap

**v0.1:** Standard Laravel `app/Providers/RouteServiceProvider.php` and
`app/Http/Kernel.php` pattern.

**v0.2:** Laravel 13 `bootstrap/app.php` consolidates route registration and
middleware groups. All subapp routes (`admin`, `private`, `public`) are
registered here. All middleware groups (`admin.web`, `private.web`, `public.web`,
`private.api`, `public.api`, `tenancy`) are declared here.

---

## Subapp Split

**v0.1:** A single application namespace (`App\Http\Controllers\*`) served all
user surfaces. Central admin, tenant staff, and public citizens shared the same
route group, middleware, and Blade root. Spanish namespace prefixes were used
throughout (`App\Http\Controllers\Tesoreria`, etc.).

**v0.2:** Three distinct subapps with hard boundaries:

| Subapp | Namespace | Routes | Auth Guard | Inertia Root |
|--------|-----------|--------|-----------|--------------|
| Admin | `App\Admin` | `routes/admin` | `admin` | `admin.blade.php` |
| Private | `App\Private` | `routes/private` | `private` | `private.blade.php` |
| Public | `App\Public` | `routes/public` | `public` | `public.blade.php` |

Each subapp has its own Vite entry, Inertia middleware, and frontend tree.
Admin routes are registered on central domains only. Private and Public routes
are tenant-aware.

### Portals and entities (feature/entity-portals)

The subapp split was later renamed and extended:

- `Private` became the **Office** portal and `Public` the **Counter** portal:
  `App\Office` / `App\Counter`, `routes/office` / `routes/counter`,
  `resources/js/office` / `resources/js/counter`, guards `office` / `counter`,
  route names `office.*` / `counter.*`, tables `office_users` / `counter_users`.
  Office URLs moved from `/private` to `/office`; Counter stays prefix-less. Only
  the `/private/api/v1` gateway aliases (eCollect agent, eCollect and Wompi
  payment confirmations) remain.
- `App\Admin` was flattened into `app/Models` and `app/Http`, since Admin code
  (tenants, admin users, the financiero bridge) is used by every part of the app.
- Polymorphic `*_type` columns store morph-map aliases instead of class names,
  so later renames no longer need data rewrites.
- A central `entities` table (with `entity_levels`) records every organization
  served. An entity optionally owns one tenant and switches the Office and
  Counter portals on or off; Office modules are Pennant features scoped to the
  entity. Admin manages entities and the central welcome page lists them.
- `migrate:dfu` is retired: every v0.1 tenant has been migrated. The `dfu:`
  namespace now holds the tools that move Financiero data into AMS
  (`migrate:dfu-property-tax-agreements` became `dfu:property-tax-agreements`,
  keeping the old name as an alias).

See `docs/plans/entity-portals.md` for the rollout.

---

## Authentication

**v0.1:** Tenant staff authenticated via `FinancieroUser` model. No separate
guard for public users vs. staff.

**v0.2:**

- `AdminUser` — platform maintainers, central domain only.
- `PrivateUser` — tenant staff, authenticated through the `private` guard.
- `PublicUser` — tenant citizens, authenticated through the `public` guard.

`FinancieroUser` has been removed. Subapp-aware redirect behavior is handled
via `Authenticate::redirectUsing()` in the service provider.

---

## Database Schema

**v0.1:** Legacy mixed Spanish/English column names. No ULID primary keys. Many
models used integer auto-increment PKs. No central schema separation from tenant
schema.

**v0.2:**

- Central schema in
  `database/migrations/2026_06_02_000000_create_central_schema_tables.php`.
- Tenant schema in
  `database/migrations/tenant/2026_06_02_000000_create_tenant_schema_tables.php`.
- Treasury and Property Tax domain uses ULID primary keys throughout.
- English column names on all new models.
- Telescope and Pulse tables included as first-class application migrations
  (not package-generated separately).

---

## Tenancy

**v0.1:** Tenancy initialization was implicit and inconsistent. Some routes
ran without a tenant context.

**v0.2:** Tenancy is enforced by the `tenancy` middleware group, which prevents
access from central domains and initializes tenancy by subdomain. Private and
Public route groups include this middleware. Admin, console commands, and queued
jobs must explicitly initialize a tenant context when querying tenant models.

---

## Property Tax Domain

**v0.1:** `app/Helpers/Tesoreria/Liquidacion.php` was the calculation
monolith — a stateful class accumulating totals across fiscal years, interest,
caps, and incentive discounts in a single imperative flow. Spanish names
throughout (`predios`, `avaluos`, `liquidacion`, `estatutos`, etc.).

**v0.2:** The domain is restructured into distinct layers:

- **Models:** `Property`, `PropertyRecord`, `PropertyOwner`, `Assessment`,
  `AssessmentDetail`, `Invoice`, `AccountStatement`,
  `MassAccountStatementGeneration`, `PersuasiveInvoiceGeneration` (renamed
  from `MassInvoiceGeneration` on 2026-07-08 — there is no separate "mass
  regular invoice" feature; the model was always the persuasive/collection
  invoice batch, just misnamed at first), `Statute`, `RateSetting`,
  `IncentiveDiscount`, `InterestDiscount`, `PropertyType`, `FiscalUnit`,
  `FiscalUnitValue`, `InterestRate`, `RateCap`, `RateFilter`.
- **Calculators** (`app/Private/Calculators/Treasury/PropertyTax/`): pure,
  stateless, receive context objects and return result objects.
- **Services** (`app/Private/Services/Treasury/`):
  - `PropertyTaxCalculationContextResolver` — resolves applicable rate settings,
    interest calculator, discounts, and prior assessment for a given record.
  - `PropertyTaxCalculationService` — orchestrates calculation across all unpaid
    records for a property.
  - `PropertyTaxDocumentGenerationService` — generates and persists `Invoice`
    and `AccountStatement` models.
  - `PropertyTaxDueDateResolver` — derives due dates from statute configuration
    (prior debt, incentive discount end, or interest start month).
- **Callables** (`app/Private/Callables/Treasury/PropertyTax/`): enumerable
  filter and cap logic (`RateFilterCallables`, `RateCapCallables`) wired via
  `RateFilterType` and `RateCapType` enums.

**Key calculation changes from v0.1:**

- Caps are applied before incentive discounts (v0.1 applied them after).
- `gross_value` and `net_value` replace the `uncapped_value` concept on
  `AssessmentDetail` — `gross_value` is pre-cap, `net_value` is post-cap and
  serves as the interest base.
- Rate caps (`law44of1990`, `law1995of2019`) detect new construction via
  `isNewConstruction()` and skip the cap; `law1995of2019` also skips for
  economic destinations `'R'` and `'S'`.
- Multi-year recursive lookback removed (see `gaps.md` for rationale).
- `interest_start_month` is set explicitly on the statute rather than derived
  from the last incentive discount period end date.
- Due dates are computed by `PropertyTaxDueDateResolver` using statute
  configuration.

---

## Document Generation

**v0.1:** `FacturaPredialController` generated invoices inline with GS1-128
barcodes. `EstadoCuentaController` generated account statements with CSV export.
`PazYSalvoController` handled clearance certificates. `FacturaMasivaController`
handled mass invoice batch generation. All PDF output used DomPDF.

**v0.2:**

- PDF output uses DOMPDF via `Pdf::view()->driver('dompdf')`.
- `InvoiceController::download()` streams DOMPDF-rendered
  `pdf.treasury.property-tax.Invoice`.
- `AccountStatementController::download()` streams DOMPDF-rendered
  `pdf.treasury.property-tax.AccountStatement`.
- `MassAccountStatementGenerationController` and
  `PersuasiveInvoiceGenerationController` (renamed from
  `MassInvoiceGenerationController` — see the Models list above) handle batch
  generation with Excel exports and event logging. There is no separate
  "mass regular invoice" controller in v0.2 — see `gaps.md` §2 for the
  v0.1-mapping caveat this rename raises.
- Public download routes: citizens can download invoices and account statements
  directly from `/predial/{property}/facturas/{invoice}/descargar` and
  `/predial/{property}/estados/{account_statement}/descargar`.
- `PropertyTaxBarcodeService` generates the GS1-128 payment barcode (reading
  bank configuration from financiero's `codigosbarras` table), persisted on
  `Invoice` and rendered in the PDF via `DNS1DFacade::getBarcodePNG()`.

**Remaining gaps:** CSV account statement export not yet ported; clearance
certificate and debt forgiveness flows are still stubs (persuasion invoice is
no longer a gap — see "Persuasive Invoice / Collection Notices" above).

---

## Payment Processing

**v0.1:** Nuvei, Wompi, and Ecollect integrations with working webhook
controllers and route wiring.

**v0.2:**

- Nuvei intentionally dropped.
- `WompiElectronicPaymentService` and `EcollectElectronicPaymentService`
  exist, consolidated behind a single `ElectronicPaymentWebhookController`
  (`App\Private\Http\Controllers\Api`), wired to
  `private.api.v1.electronic-payments.webhook`.
- Ecollect's webhook path verifies `SessionToken` on every call and persists
  `service_data` in the same write that transitions status (2026-07-15).
  Wompi's `updateElectronicPayment()` is still an empty stub — see `gaps.md` §3.
- Public payment flow UI exists (`ElectronicPaymentController::initiate()` and
  `result()`).

---

## Persuasive Invoice / Collection Notices

**v0.1:** `NotificacionesController` served single and mass PDF routes under
`/notificaciones`, reading a `facturas_masivas` table populated externally
(no v0.1 writer code). `FacturaPersuasivaController` handled collection
letters.

**v0.2 (2026-07-09, 2026-07-15):** Rebuilt per v0.2 patterns instead of
uncommented from the legacy controller. An earlier `PersuasiveNotice` model
was tried and then deleted outright in favor of reading `PersuasiveInvoice`
directly. Current shape:

- `PersuasiveInvoice`/`PersuasiveInvoiceGeneration` models, `GenerateMassPersuasiveInvoices`
  job, inline `MassPersuasiveInvoiceExport` (XLSX produced alongside the PDF
  bundle in the same job — no separate export step).
- `PersuasiveInvoiceGenerationController` (staff-facing) and
  `App\Public\Http\Controllers\Page\LegalNotificationController` (public,
  under `/notificaciones`) replace the v0.1 controllers.
- All generated files unified under `private/persuasive-invoices/{id}/` via
  `Storage::disk('local')`, so the storage backend can change without
  touching application code.

---

## Financiero Bridge

**v0.1 / early v0.2:** financiero (this app's legacy predecessor, still
running in parallel under `docker/dev/financiero/src` for domains not yet
migrated) and AMS integrated by reaching directly into each other's
databases: financiero ran raw `mysqli` SQL against AMS's tenant databases via
`Laravel\DB`, and embedded AMS pages in iframes by passing the legacy user's
**plaintext password as a GET query parameter**. AMS read financiero's own
database via `Tenant::legacyDatabase()`, consumed by `FinancieroAudit` and
`FinancieroTreasuryParameters`.

**v0.2 (2026-07-14 onward):** Replaced with authenticated HTTP APIs in both
directions. Full design record:
`docs/superpowers/plans/2026-07-14-financiero-ams-bridge-refactor.md`.

- New guard `financiero_service` (`config/auth.php`), backed by
  `App\Models\FinancieroServicePrincipal` (central schema, Sanctum tokens
  scoped with abilities like `property-tax:read`/`property-tax:write`/`payroll:read`).
- New AMS-side API surface under `/private/api/financiero/*`
  (`app/Private/Http/Controllers/Api/Financiero/{PropertyTax,HumanResources}/`),
  covering property search, account statements, assessments, invoices,
  payment receipts, authorized invoices, agreements, exógena reports,
  environmental rate settings, and payroll operator settings/raw sheets.
- Embed login no longer passes a password over the wire: financiero calls
  `POST /private/api/financiero/embed-tokens` to mint a short-TTL Sanctum
  token, then `GET /private/embed/login` exchanges it for a real AMS session
  and redirects with `?embedded=1` (AMS's existing `isEmbedded` Inertia prop
  convention, previously unused by financiero).
- financiero's `usuarios` table remains the authority on staff identity; AMS's
  `PrivateUser` is a mirror. The embed-token flow syncs a missing
  `PrivateUser` on first embed by verifying the password against financiero's
  own `/verify-credentials` endpoint — no plaintext password ever reaches
  AMS's database or logs, and the earlier "AMS credential challenge" round
  trip was dropped once it was confirmed financiero is already an
  authenticated server-to-server caller (commit `7500b28d`).
- AMS's outbound direction (`FinancieroApiClient`, HTTP) replaced
  `Tenant::legacyDatabase()` for `FinancieroAudit` and
  `FinancieroTreasuryParameters`. Several other legacy call sites
  (`PropertyTaxBarcodeService`, `PazYSalvoController`, `PrescripcionController`,
  `PayrollSheetController`, `PredialTransactionContabilidad`,
  `ContabilidadPrescripcion`, `FinancieroPropertyTaxAssessmentStorage`) still
  use raw `legacyDatabase()` access — this migration is not finished; see
  `gaps.md` §6.
- The custom `App\Models\PersonalAccessToken` model was removed in favor of
  Sanctum's default, as part of wiring the embed-token flow (commit `9e3d3ce6`).

---

## Agreement / Payment-Plan Domain

**v0.1:** `predial_acuerdos`/`predial_abonos` — installment payment
agreements spanning multiple properties and fiscal years — lived entirely in
financiero (`ReciboTrait.php`/`LiquidacionTrait.php`), with no AMS-side
concept at all.

**v0.2 (2026-07-15):** New `Agreement`/`AgreementInstallment`/`AgreementPayment`
models (`app/Private/Models/Treasury/PropertyTax/`), following the same
polymorphic `document`/`property_tax_assessments_documents` pivot pattern
already used by `Invoice`/`AccountStatement`/`PersuasiveInvoice`.
`PropertyTaxDocumentGenerationService::createAgreementFromAccountStatement()`
builds an agreement and its installments from an existing account statement.
Currently wired only to the Financiero API bridge (`AgreementController`,
`AgreementPaymentController`) — no staff-facing Inertia UI exists yet.

---

## Frontend

**v0.1:** Single Blade/Inertia entry. Spanish page names. No subapp split in
the frontend tree. Ziggy `route()` helper used for all navigation.

**v0.2:**

- Three separate Vite entries: `resources/js/admin.ts`, `resources/js/private.ts`,
  `resources/js/public.ts`.
- Shared utilities in `resources/js/shared/` (components, composables, types,
  formatting).
- Laravel Wayfinder replaces `route()` — Wayfinder action objects are imported
  from `@/actions/` and passed directly to `<Link>` and `<Form>`.
- Public portal redesigned with an emerald design system. Atomic components
  extracted to `resources/js/public/components/`.
- Flash message keys namespaced per subapp; `raw_error` removed from shared
  Inertia props.
- Assessment pages (`resources/js/private/pages/treasury/assessments/{Index,Show}.vue`)
  were reintroduced as real staff-facing pages (2026-07-15), reversing an
  earlier decision to embed assessment data only in invoice/account-statement
  flows.
- Number formatting utilities extracted to `resources/js/shared/formatting/numbers.ts`.

---

## Tooling and Developer Infrastructure

**v0.1:** Standard Laravel Sail. Telescope served at default path.

**v0.2:**

- Docker images include WeasyPrint and Puppeteer.
- Telescope served at `/admin/telescope` (guarded by admin auth, disabled by
  default).
- Pulse served at `/admin/pulse` (guarded by admin auth, disabled by default).
- Laravel Pint for PHP formatting (`vendor/bin/pint --dirty --format agent`).
- Laravel Wayfinder Vite plugin generates TypeScript action functions from
  controllers and routes.
- MCP server (`database-schema`, `database-query`, `search-docs`, `get-absolute-url`,
  `browser-logs`) available for developer tooling.

---

## Entity Settings and Payment Settings in the Tenant Database

**Before:** the central `tenants` row carried the entity's business data
(legal name, department, tax identification, contact details, bank account,
payroll operator, persuasive invoice layout) and the central
`electronic_payment_settings` table held the gateway credentials keyed by
`tenant_id`, which forced `tenancy()->central()` hops and exposed the whole
tenant row (including `data`) to every Inertia page.

**Now (feature/tenant-settings):** the business data also lives in the
single-row tenant table `entity_settings`, and the payment settings in a
tenant table under the same ids. Every write lands in both copies. The
per-tenant feature `tenant-settings` chooses which copy is read
(`EntitySetting::current()`, `ElectronicPaymentService`) and where the
business data is edited: Admin's tenant form while it is off, Office once it
is on. Pages get a whitelisted `entity.settings` prop instead of the `tenant`
prop, PDFs read `$entitySettings`, and a tenant migration fills the
tenant copies with the values written before this release. The destructive
cleanup of the central columns and table is a separate, later release. See
`docs/data-tenancy-legacy.md`.

---

## Naming and Language

**v0.1:** Spanish names throughout — classes, routes, columns, and UI labels
used Colombian Spanish terms (`predio`, `avaluo`, `liquidacion`, `estatuto`,
`unidad monetaria`, etc.).

**v0.2:** English domain names for all new code. Legacy Spanish terms are
retained only in:

- `app/Private/Helpers/Treasury/Liquidacion.php` (transitional, do not extend);
- commented-out legacy route blocks;
- `lang/es_CO/` translation files (UI strings remain in Spanish);
- `MigrateDFU` command (migrated v0.1 tenant data into the v0.2 schema;
  retired on 2026-12-06).
- `dfu:` commands, which move Financiero data into AMS.
