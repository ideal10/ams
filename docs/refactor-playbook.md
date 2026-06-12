# Refactor Playbook

This guide explains how to continue the 0.1 to 0.2 refactor without drifting
back into the old structure.

## Refactor Goal

0.2 is meant to turn AMS into a maintainable Accounting Management System with
clear boundaries:

- Admin for central platform operations;
- Private for tenant staff operations;
- Public for citizen-facing tenant operations;
- Shared for common UI and frontend utilities;
- explicit domain models and services for treasury behavior.

The refactor is not a mechanical namespace rename. It includes domain modeling,
route cleanup, frontend separation, tenant-awareness, and safer public/private
data boundaries.

## What Changed From 0.1

0.1 shape on `main`:

- broad top-level Laravel folders;
- `Tesoreria` and `Predio` naming;
- `resources/js/Pages` and `resources/js/Layouts`;
- route files such as `routes/tenant.php`, `routes/public.php`,
  `routes/financiero/tesoreria.php`;
- calculation behavior spread across helpers such as `Liquidacion` and
  controller/page code;
- central/admin and tenant staff concepts closer together.

0.2 target:

- `app/Admin`, `app/Private`, `app/Public`;
- `resources/js/admin`, `resources/js/private`, `resources/js/public`,
  `resources/js/shared`;
- route groups in `bootstrap/app.php`;
- tenant-aware Private and Public route groups;
- `Treasury` namespace for the module;
- `Property`, `PropertyRecord`, `PropertyOwner`, `PropertyTaxAssessment`, and
  related models;
- calculator services for assessment and interest logic;
- explicit public data exposure.

## Migration Classifications

Every refactor task should be classified before implementation.

### Direct Migration

Use when old behavior can move directly to a new owner with minimal logic
change.

Example:

- a `Tesoreria` settings CRUD screen becomes a Private Treasury settings
  controller and a page under `resources/js/private/pages/treasury/settings`.

Expected work:

- rename domain classes where appropriate;
- move controller to `App\Private\Http\Controllers\Treasury`;
- move page to the private tree;
- route under `routes/private/web/treasury.php`;
- update route names and imports;
- add or update tests.

### Behavioral Rewrite

Use when old behavior depends on 0.1 structures that 0.2 intentionally replaces.

Example:

- a property tax liquidation helper returning a large array becomes an
  assessment calculator plus persisted assessment details.

Expected work:

- understand old behavior on `main`;
- write down the business rule being preserved;
- implement against new models/services;
- avoid preserving old array shapes unless a compatibility endpoint requires
  them;
- add calculator/service tests.

### Compatibility Adapter

Use when the system must temporarily speak to old databases, external formats,
or payment systems.

Example:

- importing legacy `predio` data into new `properties`, `property_records`, and
  `property_owners`.

Expected work:

- isolate legacy language in an adapter, importer, migration script, or
  dedicated compatibility service;
- convert to new domain models as early as possible;
- do not leak old naming into new controllers or Vue pages;
- document known field mappings.

### Quarantine

Use when a legacy page or process is intentionally kept in place while the
target implementation is not ready.

Current examples:

- `resources/js/private/pages_`;
- `resources/js/public/pages_`;
- commented legacy routes in `routes/private/web/treasury.php`.

Expected work:

- do not expand quarantined code unless the task is to keep production behavior
  alive;
- keep route exposure explicit;
- create a migration issue or TODO if behavior remains important.

## Standard Feature Migration Workflow

1. Identify the old 0.1 behavior on `main`.
2. Identify the 0.2 owner: Admin, Private, Public, or Shared.
3. Map old names to new names.
4. Decide whether the work is direct migration, behavioral rewrite,
   compatibility adapter, or quarantine.
5. Create or update backend routes in the correct route file.
6. Create or update the controller under the correct subapp namespace.
7. Move validation into request classes when writes are non-trivial.
8. Implement business logic in services, jobs, or model methods as appropriate.
9. Create or update Vue pages under the correct frontend tree.
10. Use shared frontend components only when the component is truly reusable.
11. Add tests for the risky part: route access, service calculation,
    persistence, permissions, or public data exposure.
12. Run the smallest meaningful verification command.
13. Update documentation when a pattern changes.

## Backend Migration Rules

Use these placements:

- Admin controllers: `app/Admin/Http/Controllers`.
- Private controllers: `app/Private/Http/Controllers`.
- Public controllers: `app/Public/Http/Controllers`.
- Private Treasury models: `app/Private/Models/Treasury`.
- Treasury settings models: `app/Private/Models/Treasury/Settings`.
- Treasury services: `app/Private/Services/Treasury`.
- Payment-processing controllers: under
  `app/Private/Http/Controllers/Treasury/PaymentProcessing` unless the route is
  explicitly public-facing.
- Jobs: `app/Private/Jobs/<Module>` for tenant jobs.
- Helpers: use sparingly. Prefer services for business workflows.

When moving a class:

- update namespace;
- update imports;
- update policies;
- update factories and seeders;
- update route names and Inertia component names;
- update frontend types;
- update tests.

## Frontend Migration Rules

Old 0.1 frontend path:

- `resources/js/Pages`;
- `resources/js/Layouts`;
- `resources/js/Components`.

New 0.2 frontend paths:

- `resources/js/admin/pages`;
- `resources/js/admin/layouts`;
- `resources/js/private/pages`;
- `resources/js/private/layouts`;
- `resources/js/public/pages`;
- `resources/js/public/layouts`;
- `resources/js/shared/components`;
- `resources/js/shared/composables`;
- `resources/js/shared/types`.

Use lowercase path segments for page folders unless an existing local pattern
requires otherwise. Prefer route-oriented page paths:

- `resources/js/private/pages/treasury/properties/Index.vue`;
- `resources/js/private/pages/treasury/settings/interest-rates/Create.vue`;
- `resources/js/public/pages/property-tax/Show.vue`.

Keep migrated pages out of `pages_`. Once a page is migrated:

1. move it to `pages`;
2. update controller Inertia path;
3. update imports;
4. remove or archive the old `pages_` version if no route uses it.

## Naming Migration Table

Use this table as the default mapping unless a domain expert gives a more
precise name.

| 0.1 name | 0.2 name |
| --- | --- |
| Financiero | AMS, Accounting Management System |
| Tesoreria | Treasury |
| Predio | Property |
| PredioInformacion | PropertyRecord |
| PredioPropietario | PropertyOwner |
| PredioTipo | PropertyType |
| HistorialPredio | PropertyRecord or explicit history concept |
| Avaluo | appraisal value on PropertyRecord, or a dedicated Appraisal model if needed |
| Estatuto | PropertyTaxStatute |
| Interes | InterestRate |
| Descuento | PropertyTaxIncentiveDiscount or PropertyTaxInterestDiscount |
| DestinoEconomico | PropertyTaxEconomicDestination |
| CodigoDestinoEconomico | PropertyTaxEconomicDestinationCode |
| RangoAvaluo | CurrencyUnitRange or rate/filter setting, depending on old usage |
| UnidadMonetaria | CurrencyUnit |
| VigenciaUnidadMonetaria | CurrencyUnitValue |
| FacturaPredial | PropertyTaxInvoice |
| EstadoCuenta | PropertyTaxAccountStatement |
| PazYSalvo | PropertyTaxClearanceCertificate |
| Prescripcion | PropertyTaxForgiveness or legal prescription workflow, depending on usage |
| PredialTransaction | PropertyTaxPaymentTransaction |
| Liquidacion | PropertyTaxAssessment or calculator result |

Do not blindly rename if the old concept had multiple responsibilities. Split
it into explicit 0.2 concepts.

## When to Keep Spanish Names

Keep Spanish names only when:

- the name is a legal document name shown directly to users;
- the name is part of an external provider schema;
- the name is part of a legacy table/column that has not been migrated;
- the domain meaning would be less clear in English because the law uses a
  fixed Spanish term.

In those cases, isolate the Spanish term at the boundary. Convert to the
English domain model immediately after import or before rendering new 0.2 UI.

## Route Name Migration

Use names that reflect subapp and module.

Examples:

- `admin.tenants.index`;
- `private.treasury.properties.index`;
- `private.treasury.property_tax_settings.property_types.index`;
- `public.property-tax.index`.

The current code may also use `org.*` route prefixes in controllers and Vue
pages. Treat this as a transitional inconsistency. For new work, prefer the
route name generated by the current route group. If a file already uses `org.*`
because embedded clients or generated Ziggy routes depend on it, do not break
that area casually. Normalize route names deliberately as its own refactor.

## Do Not Do These Things

- Do not add new code under `app/Http/Controllers/Tesoreria`.
- Do not add new code under `app/Models/Tesoreria`.
- Do not add new pages under `resources/js/Pages`.
- Do not copy large 0.1 helpers into 0.2 services unchanged.
- Do not expose Private models directly to Public pages without checking
  sensitive fields.
- Do not add broad shared abstractions just to avoid one duplicate line.
- Do not use old route files from `main` as 0.2 route placement.
- Do not reactivate commented routes without verifying controller, policy,
  page, and route-name compatibility.
- Do not implement business calculations in Vue.

## Refactor Completion Criteria

A migrated area is considered complete when:

- it has 0.2 namespace and frontend placement;
- it uses new domain language;
- it is reachable through the correct subapp route group;
- it has no dependency on `pages_`;
- it does not depend on commented legacy routes;
- it uses services for non-trivial workflows;
- it has meaningful tests or a documented manual verification path;
- it does not leak internal data across Public/Private/Admin boundaries.

