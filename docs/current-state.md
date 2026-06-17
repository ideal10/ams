# Current State

This document records the state of the 0.2 branch as observed during the
documentation pass. It is meant to help developers understand what is stable,
what is transitional, and where not to overfit assumptions.

## Branch Context

Current working branch:

- `develop/v0.2`.

Historical baseline:

- `main` contains the 0.1 application shape.

The 0.2 branch is already significantly different from `main`. It introduces:

- Laravel 13 style app bootstrap;
- Admin, Private, and Public backend namespaces;
- separate Inertia roots and Vite entries;
- new property-tax domain models;
- new Treasury calculation services;
- electronic payment services (`ElectronicPaymentService`,
  `WompiElectronicPaymentService`, `EcollectElectronicPaymentService`) and
  the central `ElectronicPaymentSetting` model;
- Telescope and Pulse tables as first-class application migrations;
- Docker/Sail development setup changes;
- schema migration changes (ULID PKs across Treasury domain);
- test directory separation, with `tests/TenantTestCase.php` as the
  tenant-context base class (the earlier `TestTenantCase` was renamed and
  removed);
- consolidated authentication (`FinancieroUser` has been removed; tenant staff
  use `PrivateUser`);
- default app locale set to `es_CO` (Colombian Spanish), with `lang/es_CO/`
  as the active translation directory.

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
- `/admin` dashboard behind `admin.auth`;
- `/admin/tenants` resource routes behind `admin.auth`.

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
- an empty `private.auth:api` group.

Private Treasury active route shape is still small:

- `/private/treasury`;
- `/private/treasury/property_tax`.

The file contains a large commented legacy route block. Treat that block as
reference material only.

### Public

Current file:

- `routes/public/web.php`.

Active routes:

- `/`;
- public auth routes from `routes/public/auth.php`;
- `/predial`;
- `/predial/buscar`;
- `/predial/{property}`.

Public routes are tenant-aware and have the route name prefix `public.`.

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

- Treasury property indexes and show pages;
- Treasury assessment pages;
- Treasury account statement pages;
- Treasury settings pages for currency units, interest rates, interest
  discounts, property types, and related settings.

Current transitional pages:

- `resources/js/private/pages_`.

Private layout supports embedded mode.

### Public Frontend

Current entry:

- `resources/js/public.ts`.

Current migrated pages include:

- home;
- auth login/register;
- property-tax index/show;
- settings/profile placeholder.

Current transitional pages:

- `resources/js/public/pages_`;
- `resources/js/public/components_`.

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

- route prefixes in some controllers/Vue pages use `org.*` while current route
  registration prefixes private routes as `private.*`;
- some active/new controllers are not wired by current routes;
- some route files contain commented 0.1 route groups;
- some files are empty placeholders;
- some methods return `back()` because the implementation is not migrated;
- some old Spanish class names remain in policies, jobs, helpers, and
  transitional pages;
- `Property::show()` still carries legacy-style behavior and references old
  names;
- payment controllers still contain old class references in places;
- calculation services have TODOs for caps, due dates, and exception types;
- tests are mostly placeholders after the refactor restructuring.

## Current High-Risk Areas

### Route Name Drift

The route names used by controllers and Vue pages must be checked before
assuming a page is reachable. Normalize route names deliberately.

### Public Data Exposure

Public property routes currently work with Private Treasury models. Any change
that adds fields to serialized models can affect public exposure.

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

## Current Documentation Location

Use `docs/` for tracked 0.2 internal developer guidance. The old documentation
folder has been retired; add new project documentation here unless a task is
explicitly creating a separate generated artifact or temporary work area.
