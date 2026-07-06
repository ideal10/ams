# Current State

This document records the state of the 0.2 branch as observed during the
documentation pass. It is meant to help developers understand what is stable,
what is transitional, and where not to overfit assumptions. Last updated
2026-07-02. See `refactor-changelog.md` for a structured v0.1 → v0.2 diff.

## Branch Context

Current working branch:

- `feature/ui` (long-running feature branch off `develop/v0.2`).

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
- mass invoice and account statement generation pipelines (controllers,
  routes, frontend pages, Excel exports, event logging);
- public portal redesigned with an emerald design system and atomic component
  library (`resources/js/public/components/`).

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
- Treasury routes.

Private API currently exposes:

- `private.api.v1.ziggy`;
- an empty `auth:private:api` group.

Active private Treasury routes (under prefix `private.treasury.`):

- `GET /private/treasury` — treasury index;
- `GET /private/treasury/property_tax` — property tax index;
- FiscalUnit CRUD + activeToggle;
- FiscalUnitValue store/update/destroy/activeToggle;
- InterestRate CRUD (no show) + activeToggle;
- Property index/show + trashedToggle + mainOwnerToggle;
- Invoice index (flat) + nested `properties.invoices.*` (index, create, store,
  show, destroy, trashedToggle, download);
- AccountStatement index (flat) + nested `properties.account_statements.*`
  (index, create, store, show, download);
- MassInvoiceGeneration index/create/store/show/download;
- MassAccountStatementGeneration index/create/store/show/download;
- Settings group (`property_tax_settings.*`): PropertyType, InterestDiscount,
  Statute, RateSetting, IncentiveDiscount — all except show + activeToggle.

The file retains a large commented legacy route block. Treat that block as
reference material only.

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
- Mass invoice generation (index, create, show);
- Mass account statement generation (index, create, show);
- Treasury settings pages: fiscal units, interest rates, interest discounts,
  property types, statutes, rate settings, incentive discounts.

Note: Assessment pages (`AssessmentController`, assessment Vue pages, and legacy
assessment PDF blades) were removed. Assessments are now embedded in the invoice
and account statement create/show flows.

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
- Human Resources payroll sheet parsing models/controllers;
- payment processing controllers;
- Treasury calculation services.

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
  `NotificacionesController`, `PrescripcionController`, `PazYSalvoController`,
  `UpdateIgacController`, `PredialIgacUpdateController`) still exist in the
  codebase but are not wired in v0.2 routes;
- payment controllers (`EcollectWebhookController`, `WompiWebhookController`)
  have incorrect namespaces and are not wired to any route;
- tests are partially covered — see `gaps.md` testing section for specifics.

## Current High-Risk Areas

### Public Data Exposure

Public property routes work with Private Treasury models and currently have no
systematic PII redaction. Any change that adds fields to serialized models can
affect public exposure. See `gaps.md` PII section.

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
