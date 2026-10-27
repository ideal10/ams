# Current State

This document records the state of the 0.2 branch as observed during the
documentation pass. It is meant to help developers understand what is stable,
what is transitional, and where not to overfit assumptions. Last updated
2026-07-20 (re-audited against code as of commit `ebd800db`; several claims
below were corrected — most notably, assessment pages were reintroduced, not
removed, and a new Financiero HTTP bridge subsystem now exists). See
`refactor-changelog.md` for a structured v0.1 → v0.2 diff and `gaps.md` for
the outstanding-work tracker.

## Branch Context

Current working branch:

- `develop/v0.2`. The earlier long-running `feature/ui` branch has since been
  merged into it.

Historical baseline:

- `main` contains the 0.1 application shape.

The 0.2 branch is significantly different from `main`. It introduces:

- Laravel 13 style app bootstrap;
- Admin, Private, and Public backend namespaces;
- separate Inertia roots and Vite entries;
- new property-tax domain models;
- new Treasury calculation services and calculators;
- `PropertyTaxDueDateResolver` for statute-driven due dates;
- electronic payment services (`ElectronicPaymentService`,
  `WompiElectronicPaymentService`, `EcollectElectronicPaymentService`) and
  the central `ElectronicPaymentSetting` model;
- Telescope and Pulse tables as first-class application migrations;
- Telescope and Pulse served under `/admin/telescope` and `/admin/pulse`
  (off by default, guarded by admin auth);
- Docker/Sail development setup including WeasyPrint and Puppeteer images;
- DOMPDF used for PDF generation (`Pdf::view()->driver('dompdf')`);
- schema migration changes (ULID PKs across Treasury domain);
- test directory separation, with `tests/TenantTestCase.php` as the
  tenant-context base class;
- consolidated authentication (`FinancieroUser` has been removed; tenant staff
  use `PrivateUser`);
- default app locale set to `es_CO` (Colombian Spanish), with `lang/es_CO/`
  as the active translation directory;
- Laravel Wayfinder used for frontend navigation instead of `route()`;
- flash message keys namespaced per subapp (`admin.`, `private.`, `public.`)
  to prevent cross-subapp session leakage; `raw_error` removed from shared
  Inertia flash props;
- mass account statement and persuasive/collection invoice generation
  pipelines (controllers, routes, frontend pages, Excel exports, event
  logging) — no separate "mass regular invoice" pipeline exists;
- public portal redesigned with an emerald design system and atomic component
  library (`resources/js/public/components/`);
- a **Financiero HTTP bridge**: financiero (this app's legacy predecessor,
  still running in parallel under `financiero` for domains not
  yet migrated) and AMS now integrate over authenticated HTTP APIs instead of
  reaching directly into each other's databases. See "Financiero Bridge"
  below and `gaps.md` §6 for the full inventory;
- an `Agreement`/`AgreementInstallment`/`AgreementPayment` payment-plan domain
  (installment agreements against property tax debt), wired to the Financiero
  bridge — see `gaps.md` §7;
- Sanctum's default `PersonalAccessToken` is now used directly; the earlier
  custom `App\Models\PersonalAccessToken` model was removed.

## Working Tree Caveat

The local working tree may contain WIP changes unrelated to documentation. Do
not assume every deletion or untracked file is final project intent.

Current project documentation lives under `docs/`. The older `doc/` folder has
been removed after its useful notes were migrated into this documentation set.

## Stable Direction

These are safe to treat as 0.2 direction:

- product name: AMS, Accounting Management System;
- subapp split: Admin, Private, Public;
- frontend split: `admin`, `private`, `public`, `shared`;
- backend split: `App\Admin`, `App\Private`, `App\Public`;
- tenant-aware Private/Public route groups;
- central-domain Admin route group;
- English Treasury and Property Tax domain naming;
- property tax assessment calculation through services;
- `pages_` and `components_` as temporary migration holding areas;
- `main` as historical reference, not new placement.

## Current Route Inventory

### Admin

Current file:

- `routes/admin/web.php`.

Active routes:

- `/` welcome route;
- `/admin/login` auth routes from `routes/admin/auth.php`;
- `/admin` dashboard behind `auth:admin`;
- `/admin/tenants` resource routes behind `auth:admin`.

Admin routes are registered per central domain.

### Private

Current files:

- `routes/private/web.php`;
- `routes/private/web/auth.php`;
- `routes/private/web/treasury.php`;
- `routes/private/web/gestion_humana.php` exists but is commented from the
  main private web route;
- `routes/private/api.php`.

Active private web route inclusion:

- auth routes;
- Treasury routes;
- `GET /private/embed/login` (`EmbedLoginController`) — outside `auth:private`
  by design, since it establishes the session (see "Financiero Bridge" below).

Private API currently exposes:

- `private.api.v1.ziggy`;
- an empty `auth:private:api` group;
- `private.api.financiero.*` — see "Financiero Bridge" below.

Active private Treasury routes (under prefix `private.treasury.`):

- `GET /private/treasury` — treasury index;
- `GET /private/treasury/property_tax` — property tax index;
- FiscalUnit CRUD + activeToggle;
- FiscalUnitValue store/update/destroy/activeToggle;
- InterestRate CRUD (no show) + activeToggle;
- Property index/show + trashedToggle + mainOwnerToggle;
- PropertyDataImportResult CRUD-style resource + `.file`;
- Invoice index (flat) + nested `properties.invoices.*` (index, create, store,
  show, destroy, trashedToggle, download);
- AccountStatement index (flat) + nested `properties.account_statements.*`
  (index, create, store, show, download);
- MassAccountStatementGeneration index/create/store/show/download;
- PersuasiveInvoiceGeneration index/create/store/show + downloadXlsx +
  downloadBundle;
- Notification index (staff counterpart to the public legal-notification
  flow);
- Assessment: `properties.assessments.index`, `properties.assessments.create`
  (calculation preview), `assessments.show` — real Inertia pages, not removed
  (see "Private Frontend" below);
- Settings group (`property_tax_settings.*`): PropertyType, InterestDiscount,
  Statute, RateSetting, RateFilter, RateCap, IncentiveDiscount — all except
  show + activeToggle; Statute/RateFilter/RateCap/RateSetting additionally
  expose a `.debug` endpoint for previewing evaluation against sample input.

`update_igac.index` now redirects to the v0.2 property mutations editor
(`treasury.property_mutations.*`, see `treasury-property-tax.md`).
Stub-only routes rendering `treasury/ComingSoon` (no real controller behind
them yet): `predial_igac_updates`, `cartera_predials` (debt
forgiveness), `paz_y_salvos` (clearance certificate). `EconomicDestinationController`
exists but is wired to no route at all.

The file retains a large commented legacy route block. Treat that block as
reference material only.

### Financiero Bridge

New since 2026-07-14 (see `docs/financiero-bridge.md` for the feature guide —
architecture and how to extend it — and `gaps.md` §6 for point-in-time
progress/gaps; the original design doc is
`docs/superpowers/plans/2026-07-14-financiero-ams-bridge-refactor.md`).
financiero (this app's legacy predecessor)
and AMS now integrate over authenticated HTTP APIs instead of reaching
directly into each other's databases:

- Guard `financiero_service` (`config/auth.php`), backed by
  `App\Models\FinancieroServicePrincipal` (central schema, Sanctum tokens with
  scoped abilities).
- `routes/private/api.php`, prefix `/private/api/financiero`: property-tax and
  payroll endpoints under `app/Private/Http/Controllers/Api/Financiero/{PropertyTax,HumanResources}/`.
- Embed-login flow: financiero mints a short-TTL token via
  `EmbedTokenController`, then `GET /private/embed/login` establishes the AMS
  session and redirects with `?embedded=1`.
- AMS-to-financiero direction (`FinancieroApiClient`, HTTP) backs
  `FinancieroTreasuryParameters`, `FinancieroPayrollSheetAudit` and the forgiveness / electronic-payment voucher services; several other legacy
  call sites still use raw `Tenant::legacyDatabase()` (see `gaps.md` §6 for the
  list) — the bridge migration is not finished.
- financiero-side client (in the `ams/financiero` repo, not this one): a
  `\AMS` namespace (`ams/Client.php`, `ams/Auth.php`, `ams/Embed.php`,
  `ams/PropertyTax.php`, `ams/Payroll.php`, `ams/ApiException.php`,
  `ams/Helpers.php`) wraps Guzzle calls to `/private/api/financiero/*` with a
  bearer token (`ams_service_token()`/`AMS_TOKEN`) and raises `ApiException`
  on any transport failure, non-2xx response, or non-JSON body. financiero
  also exposes a small inbound surface back to AMS
  (`api/forgiveness-vouchers.php`, `api/payroll-sheet-audit.php`,
  `api/treasury-parameters.php`, plus the transitional
  `api/property-tax-liquidations.php` / `api/property-tax-liquidation-state.php`
  mirror of invoices into `tesoliquidapredial*`), guarded by `ams_require_inbound_token()`
  checking a shared `AMS_INBOUND_TOKEN` bearer token. See `gaps.md` §6 for
  current hardening progress and the call sites still missing error handling.

### Public

Current file:

- `routes/public/web.php`.

Active routes (all under route name prefix `public.`):

- `GET /` — home;
- public auth routes from `routes/public/auth.php`;
- `GET /predial` — property tax index;
- `GET /predial/buscar` — property search;
- `GET /predial/{property}` — property show;
- `POST /predial/{property}/pagar` — initiate electronic payment;
- `GET /predial/{property}/pago/{electronicPayment}` — payment result;
- `GET /predial/{property}/facturas/{invoice}/descargar` — invoice download;
- `GET /predial/{property}/estados/{account_statement}/descargar` — account
  statement download.

Public routes are tenant-aware.

## Current Frontend Inventory

### Admin Frontend

Current entry:

- `resources/js/admin.ts`.

Current tree includes:

- default layout;
- welcome page;
- dashboard page;
- auth login page;
- tenant create/edit/index/form pages;
- admin user and tenant types.

### Private Frontend

Current entry:

- `resources/js/private.ts`.

Current migrated pages include:

- Treasury index;
- Property index and show;
- Invoice index (flat) and nested property invoices (create, show);
- Account statement index (flat) and nested property account statements
  (create, show);
- Mass account statement generation (index, create, show);
- Persuasive invoice generation (index, create, show) — note: this page tree
  was renamed from "mass invoice generation" on 2026-07-08; there is no
  separate mass-regular-invoice feature (see `gaps.md` §2);
- Assessment pages (`resources/js/private/pages/treasury/assessments/{Index,Show}.vue`);
- Treasury settings pages: fiscal units, interest rates, interest discounts,
  property types, statutes, rate settings, rate filters, rate caps, incentive
  discounts.

Note: assessment pages were reintroduced as real staff-facing pages (commit
`6fee31ab`, 2026-07-15) — an earlier version of this document said they had
been removed and folded into invoice/account-statement flows; that is no
longer accurate. `AssessmentController` under
`app/Private/Http/Controllers/Treasury/PropertyTax/` renders `Index.vue`
(list + calculation preview) and `Show.vue` (detail breakdown). A second,
separate `AssessmentController` exists under
`app/Private/Http/Controllers/Api/Financiero/PropertyTax/` — a JSON endpoint
for the Financiero bridge, not a page controller. Do not confuse the two.

Current transitional pages:

- `resources/js/private/pages_`.

Private layout supports embedded mode. All navigation uses Wayfinder action
objects imported from `@/actions/`.

### Public Frontend

Current entry:

- `resources/js/public.ts`.

Current migrated pages include:

- home;
- auth login/register;
- property-tax index, show, and payment result;
- settings/profile placeholder.

Current transitional pages:

- `resources/js/public/pages_`.

An atomic component library lives at `resources/js/public/components/`. These
are public-specific design system components (emerald color theme): `Navbar`,
`Footer`, `PageContainer`, `PropertyCard`, `StatusBadge`, `PublicPaginator`,
`SearchInput`, `TabNav`, `FieldGroup`, `FloatingInput`, `SubmitButton`,
`PayButton`, `BackLink`, `Badge`, `DetailItem`, `DetailList`, `InlineAlert`,
`LoadingSpinner`, `BrandBar`, `ResourceCards`, `FeatureGrid`, `AppCard`.

The portal uses `formatRateType()` from `resources/js/public/` for Spanish
labels on known rate type slugs.

## Current Backend Inventory

### Admin Backend

Current Admin backend is mostly tenant management:

- `AdminUser`;
- admin auth controller;
- dashboard controller;
- tenant controller;
- admin Inertia middleware;
- tenant create/update requests.

### Private Backend

Current Private backend contains:

- tenant users;
- Treasury models, controllers, jobs, helpers, services, policies;
- Human Resources payroll sheet parsing models/controllers (thin — full
  payroll parsing/approval stays in financiero; see `gaps.md` §0);
- payment processing controllers;
- Treasury calculation services;
- Agreement/payment-plan models (`Agreement`, `AgreementInstallment`,
  `AgreementPayment`) — see `gaps.md` §7;
- a Financiero API bridge subtree (`app/Private/Http/Controllers/Api/Financiero/`)
  — JSON controllers consumed by financiero, not by AMS's own Vue pages; see
  "Financiero Bridge" above.

Private Treasury is the most important WIP surface.

### Public Backend

Current Public backend contains:

- public user model;
- public auth controllers;
- home controller;
- property tax page controller;
- electronic payment page controller (placeholder, being wired alongside the
  new electronic payment services);
- public Inertia middleware;
- sensitive data transformer.

Public property-tax pages currently query Private Treasury models. This should
be revisited as public payloads mature.

## Known Inconsistencies

These inconsistencies are known and should not be copied into new work:

- some route files contain commented 0.1 route groups (treat as reference only);
- some files are empty placeholders (`EconomicDestinationController`, `Forgiveness`
  model, `ClearanceCertificate` model);
- some methods return `back()` because the implementation is not migrated;
- some old Spanish class names remain in policies, jobs, helpers, and
  transitional pages;
- legacy controllers (`FacturaMasivaController`, `CarteraPredialController`,
  `PrescripcionController`, `PazYSalvoController`, `UpdateIgacController`,
  `PredialIgacUpdateController`) still exist in the codebase; their v0.2
  routes (`cartera_predials`, `paz_y_salvos`, `predial_igac_updates`) render a `treasury/ComingSoon` placeholder instead
  of calling them — do not wire a route directly to one of these controllers
  as a shortcut, build the v0.2-native replacement instead (`NotificacionesController`
  has already been fully replaced this way — see `gaps.md` §2 — treat it as
  the model to follow, not a still-open example);
- webhook handling has been consolidated into a single
  `App\Private\Http\Controllers\Api\ElectronicPaymentWebhookController`,
  correctly namespaced and wired to `private.api.v1.electronic-payments.webhook`
  — the earlier wrong-namespace/unwired state is resolved, but
  `WompiElectronicPaymentService::updateElectronicPayment()` is still an
  empty stub (see `gaps.md` §3);
- several legacy call sites still use `tenant()->legacyDatabase()` directly
  instead of the new Financiero HTTP bridge (`PropertyTaxBarcodeService`,
  `PazYSalvoController`, `PrescripcionController`, `PayrollSheetController`,
  `PredialTransactionContabilidad`, `ContabilidadPrescripcion` — see `gaps.md` §6);
- tests are partially covered — see `gaps.md` testing section for specifics.

## Current High-Risk Areas

### Public Data Exposure

Public property routes work with Private Treasury models. Systematic PII
redaction does exist (`App\Services\PiiRedactor`, `HasPiiFields`,
`PiiMaskType`, auto-activated on Public routes via
`RedactPiiOnPublicRoutes` middleware — see `gaps.md` §5 for the full
mechanism), and `PropertyOwner` is tagged and redacted on the property
search/detail and legal-notification listing pages. But it is **not
automatic for every field on every model** — it requires each controller to
explicitly call `$this->redactor->redact(...)` on what it returns. Any change
that adds a new public code path serializing `Property`/`PropertyOwner` (or
adds new sensitive fields to `PropertyOwner::piiFields()`) must remember to
do the same redact step; there is no compile-time or automatic guarantee.
See `gaps.md` §5.

### Property Tax Calculation Boundaries

Property tax calculation is split between orchestration services and pure
calculators. Controllers should call `PropertyTaxCalculationService`; they
should not instantiate calculators directly or persist assessment details by
hand. Calculators under `app/Private/Calculators/Treasury/PropertyTax` should
receive explicit context/result objects and must not load models or keep
per-calculation mutable state.

### Tenant Context

Private and Public routes are tenant-aware. Commands, jobs, Admin routes, and
tests may not be. Confirm tenant initialization before querying tenant models.

### Legacy Helper Dependence

Legacy helpers such as `Liquidacion` are still present for transition. New
calculation behavior should not depend on them unless explicitly comparing or
bridging old behavior.

### Flash Key Namespacing

Flash messages must be set with the subapp prefix to reach the frontend (e.g.,
`session()->flash('private.success', ...)` for Private routes). Setting a flash
key without a prefix will not appear in any subapp's Inertia props. The base
`HandleInertiaRequestsBase` reads `{$this->flashPrefix}error`,
`{$this->flashPrefix}warning`, `{$this->flashPrefix}success`,
`{$this->flashPrefix}info`.

## Current Documentation Location

Use `docs/` for tracked 0.2 internal developer guidance. The old documentation
folder has been retired; add new project documentation here unless a task is
explicitly creating a separate generated artifact or temporary work area.
