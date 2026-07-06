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
  `AssessmentDetail`, `Invoice`, `AccountStatement`, `MassInvoiceGeneration`,
  `MassAccountStatementGeneration`, `Statute`, `RateSetting`, `IncentiveDiscount`,
  `InterestDiscount`, `PropertyType`, `FiscalUnit`, `FiscalUnitValue`,
  `InterestRate`, `RateCap`, `RateFilter`.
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
- `MassInvoiceGenerationController` and `MassAccountStatementGenerationController`
  handle batch generation with Excel exports and event logging.
- Public download routes: citizens can download invoices and account statements
  directly from `/predial/{property}/facturas/{invoice}/descargar` and
  `/predial/{property}/estados/{account_statement}/descargar`.

**Remaining gaps:** GS1-128 barcode not yet implemented; CSV account statement
export not yet ported; clearance certificate, persuasion invoice, and debt
forgiveness flows are stubs.

---

## Payment Processing

**v0.1:** Nuvei, Wompi, and Ecollect integrations with working webhook
controllers and route wiring.

**v0.2:**

- Nuvei intentionally dropped.
- `WompiElectronicPaymentService` and `EcollectElectronicPaymentService`
  exist but webhook controllers are not yet wired.
- Public payment flow UI exists (`ElectronicPaymentController::initiate()` and
  `result()`).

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
- Assessment pages removed; assessment data is embedded in invoice and account
  statement create/show pages.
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

## Naming and Language

**v0.1:** Spanish names throughout — classes, routes, columns, and UI labels
used Colombian Spanish terms (`predio`, `avaluo`, `liquidacion`, `estatuto`,
`unidad monetaria`, etc.).

**v0.2:** English domain names for all new code. Legacy Spanish terms are
retained only in:

- `app/Private/Helpers/Treasury/Liquidacion.php` (transitional, do not extend);
- commented-out legacy route blocks;
- `lang/es_CO/` translation files (UI strings remain in Spanish);
- `MigrateDFU` command (bridges legacy `financiero` DB data into the v0.2
  schema).
