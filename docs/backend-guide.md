# Backend Guide

AMS backend code is Laravel 13 on PHP 8.2. The 0.2 structure uses subapp
namespaces to keep platform, tenant staff, and public behavior separate.

## Backend Directory Rules

Use these paths for new backend code:

| Concern | Path |
| --- | --- |
| Admin controllers | `app/Admin/Http/Controllers` |
| Admin middleware | `app/Admin/Http/Middleware` |
| Admin requests | `app/Admin/Http/Requests` |
| Admin models | `app/Admin/Models` |
| Private controllers | `app/Private/Http/Controllers` |
| Private middleware | `app/Private/Http/Middleware` |
| Private models | `app/Private/Models` |
| Private jobs | `app/Private/Jobs` |
| Private services | `app/Private/Services` |
| Public controllers | `app/Public/Http/Controllers` |
| Public middleware | `app/Public/Http/Middleware` |
| Public models | `app/Public/Models` |
| Public services | `app/Public/Services` |
| Shared Laravel middleware | `app/Http/Middleware` |
| Shared providers | `app/Providers` |
| Cross-cutting traits | `app/Traits` |
| Cross-cutting enums | `app/Enums` |

Do not add new subapp code to top-level `app/Http/Controllers` unless it is a
truly shared base controller.

## Controllers

Controllers should be thin request-flow objects.

They can:

- receive route model bindings;
- authorize access;
- call form requests or inline validation for small read filters;
- call services;
- compose Inertia props;
- redirect with flash messages;
- return JSON for small API endpoints.

They should not:

- contain property tax formula logic;
- contain external payment-provider protocol details beyond orchestration;
- perform large imports directly;
- expose private model payloads to public pages without transformation;
- duplicate calculations already provided by services.

Use constants for repeated Inertia and route prefixes where existing local code
does so:

```php
protected const INERTIA_PREFIX = 'treasury/properties';
protected const ROUTE_PREFIX = 'private.treasury.properties';
```

Some current controllers still use `org.*` route prefixes. Treat this as
transitional and avoid expanding it unless the surrounding area still depends on
it.

## Requests and Validation

Use form request classes for create/update flows with non-trivial validation.

Inline validation is acceptable for:

- small filter parameters;
- prototype-only reads;
- simple temporary endpoints.

For tenant staff writes, place requests under the Private namespace once that
area has request folders. If a folder is missing, create it rather than placing
new requests in old top-level 0.1 paths.

Validation should use business names, not raw legacy names, unless the request
is an adapter for legacy input.

## Models

Models should represent persisted domain concepts.

Good model responsibilities:

- relationships;
- casts;
- fillable/guarded fields;
- local scopes;
- accessors for lightweight derived data;
- model-specific helper methods that do not orchestrate full workflows.

Avoid placing these in models:

- large calculation pipelines;
- provider integrations;
- import parsing;
- route-specific response shaping;
- public redaction logic.

Use services for those.

## Schema Column Types

When adding new migrations or reviewing schema migration changes, prefer
consistent column types for recurring data shapes:

| Data shape | Recommended type |
| --- | --- |
| standard whole numbers | `int` |
| small whole numbers | `smallint` |
| large whole numbers and Laravel IDs | `bigint` |
| approximate non-financial numeric values | `double` |
| percentages | `decimal`/`numeric(8,2)` |
| small to medium exact non-currency values | `decimal`/`numeric(11,2)` |
| large currency values | `decimal`/`numeric(29,2)` |
| variable short text | `varchar` |
| long text | `text` |
| date without time | `date` |
| timestamp or date with time | `datetime` |

Use exact decimal/numeric types for money, tax rates, discounts, and other
financial values. Do not use floating point types for persisted currency.

## Scopes and Traits

The project has useful cross-cutting traits:

- `InYearScope`;
- `InYearRangeScope`;
- `InMonthScope`;
- `InMonthRangeScope`;
- `TrashedAttribute`;
- `HasEnumMaps`;
- `HandlesSoftDeletes` where applicable.

Prefer these over repeating common date-range and soft-delete query logic.

If a scope is domain-specific, keep it on the model.

Example:

- `PropertyRecord::latest()` orders by fiscal year and creation time. That
  belongs on `PropertyRecord`.

## Services

Services are the preferred location for reusable business workflows.

Current examples:

- `PropertyTaxCalculationService`;
- `PropertyTaxCalculationContextResolver`;
- `PropertyTaxDocumentGenerationService`;
- `ElectronicPaymentService` (with `WompiElectronicPaymentService` and
  `EcollectElectronicPaymentService` provider implementations);
- `FinancieroPayrollSheetAudit` (payroll-sheet audit entries, via `FinancieroApiClient`);
- `FinancieroPropertyTaxLiquidation` (transitional mirror of invoices into Financiero's `tesoliquidapredial*`, via `FinancieroApiClient`; see `financiero-bridge.md`).

Use a service when:

- the logic has multiple steps;
- the logic is used by more than one controller/job;
- the logic needs direct tests;
- the logic combines models and external state;
- the logic would make a controller hard to read.

Service style:

- inject collaborators in the constructor;
- expose a small workflow API such as `calculate()` or `calculateAndPersist()`;
- keep persistence explicit;
- avoid reading request input directly.

Example pattern:

```php
$assessments = $propertyTaxCalculationService->calculateAndPersist($property);
```

Calculation-only objects belong outside `Services`. Property tax calculators
live under `app/Private/Calculators/Treasury/PropertyTax` and receive explicit
context objects instead of loading models or storing workflow state.

## Jobs

Use jobs for long-running tenant work:

- imports;
- mass invoice generation;
- large account generation;
- transfers from legacy systems;
- recalculation jobs.

Place new tenant jobs under `app/Private/Jobs/<Module>`.

Jobs must be tenant-safe. Check whether the job is dispatched from a tenant
route, central route, scheduler, or command. If it may run outside initialized
tenancy, it must explicitly initialize the tenant or accept tenant context.

## Policies

Policies live near the models they protect, especially inside tenant module
paths.

The legacy Spanish-named Treasury policies (`DescuentoPolicy`,
`EstatutoPolicy`, `PredioEstratoPolicy`, etc.) have been removed during the
property-tax refactor. Treasury currently has no active policy classes; add
English-named policies next to the relevant `PropertyTax\*` model when access
control is reintroduced.

Do not rely only on frontend visibility for permissions. Staff routes should
authorize write actions server-side.

### Private roles and permissions

Private staff authorization uses spatie/laravel-permission on the `private`
guard (`PrivateUser` has `HasRoles` and `$guard_name = 'private'`).

- The permission catalog is code: `App\Private\Enums\Authorization\Permission`
  (`{module}.{resource}.{action}`, labels in `lang/es_CO/private.php` under
  `authorization.*`). `RoleName` holds the built-in roles and their default
  permissions. `super_admin` passes every check through `Gate::before`, holds
  no explicit permissions and cannot be edited or deleted.
- `PermissionCatalogSynchronizer` mirrors the catalog into the tenant database.
  It is idempotent, never deletes and never overwrites permissions a tenant
  already edited on an existing role. The tenant migration runs it for new
  tenants; run `php artisan private:sync-permissions` (or
  `tenants:run private:sync-permissions`) after adding a permission or role.
- Routes are protected by `AuthorizeRoutePermission` (on the `auth:private`
  group), which looks the route name up in `RoutePermissionMap` and denies any
  named route that is not mapped. **A new Private staff route must be added to
  `RoutePermissionMap`**; `RoutePermissionCoverageTest` fails otherwise. Use
  policies in addition when a rule depends on the record
  (`PayrollSheetPolicy` shows the permission-based pattern).
- Existing and `migrate:dfu`-imported staff become `super_admin`, because v0.1
  had no roles and everyone could do everything. Users created on the fly by an
  embed login (Financiero tells AMS who is logging in) are created without a
  password and get `config('private.embed_default_role')`; the `embed-tokens`
  response also returns that user's `roles` and `permissions`.
- Test users: `PrivateUser::factory()` is a super admin by default; use
  `withoutRoles()`, `withRole(RoleName::X)` or `withPermissions(...)` to test
  restricted access.
- The permission cache key follows the active tenant
  (`ScopePermissionCacheToTenant`), so tenants never share cached roles.

### Audit trail

Sensitive writable models use `App\Models\Concerns\AuditsChanges` (a wrapper
over spatie/laravel-activitylog). By default it logs old/new values of every
table column except the ones in `AuditsChanges::NEVER_LOGGED` (passwords,
tokens, `barcode_bytes`, files, gateway payloads, progress noise), only when
something changed. Override `auditedAttributes()` to whitelist columns,
`auditExcludedAttributes()` to drop some, or `auditIgnoredOnlyChanges()` to
ignore progress-only updates.

- Every Eloquent model must either use the trait or be listed with a reason in
  `AuditCoverageTest::EXCLUDED`; adding a model forces that decision.
- Causer: the `private` guard user inside a tenant, the `admin` guard user on
  the central side, and none for webhooks, jobs and commands, which are marked
  `properties.source = system`.
- Central models (`Tenant`, `AdminUser`, `ElectronicPaymentSetting`) log to the
  central `activity_log` table. `ElectronicPaymentSetting` credentials are never
  logged: only the names of the changed keys.
- Writes that bypass model events are not audited. Prefer model operations when
  the change matters (`AnnulExpiredInvoices` and `PaymentReconciliationService`
  were converted). `migrate:dfu`, bulk inserts and `saveQuietly` stay silent on
  purpose; mass generation jobs log one summary activity on the batch instead of
  one per document.
- Role and permission assignments are logged by `AuthorizationChangeLogger`
  (`roles_attached`, `permissions_detached`, ...). The audit page is
  `private.audit.activity_log.index`.

## Exceptions and Flash Messages

- use redirects with explicit flash payloads when the failure is expected and
  user-actionable;
- use specific domain exceptions for new service logic where possible;
- avoid throwing generic `RuntimeException` for user-facing validation failures;
- keep raw exception details out of Public responses.

Shared Inertia flash props (namespaced per subapp — see `architecture.md`):

- `flash.error`;
- `flash.warning`;
- `flash.success`;
- `flash.info`.

Set flash using the subapp prefix: `session()->flash('private.success', '...')`.

## Payment Processing

Payment processing is being consolidated under explicit electronic-payment
services. Treat provider code as integration-boundary code.

Domain entry points:

- `ElectronicPayment` (tenant-side persisted transaction);
- `App\Admin\Models\ElectronicPaymentSetting` (central per-provider config);
- `App\Private\Services\Treasury\ElectronicPaymentService` (shared workflow);
- `WompiElectronicPaymentService` and `EcollectElectronicPaymentService`
  (provider-specific implementations).

Provider-specific rules:

- isolate provider signatures, webhook payload shapes, and redirect data inside
  the provider service;
- persist transaction state through the `ElectronicPayment` model;
- validate webhook authenticity before mutating paid state;
- make idempotency explicit;
- keep provider credentials on `ElectronicPaymentSetting` (Admin) and tenant
  configuration, never in Vue pages.

Older payment classes such as `PropertyTaxPaymentTransaction` have been removed.
Do not reintroduce them in new code. Nuvei is no longer wired through the new
services; if it returns, it should ship as another `ElectronicPaymentService`
implementation.

## PDF Generation

PDF templates live in `resources/views/pdf`.

Rules:

- keep PDF templates presentation-focused;
- prepare data in controllers/services;
- avoid database queries inside PDF views;
- use explicit domain names in new templates;
- preserve Spanish legal labels where required;
- use multibyte-safe string functions (`mb_convert_case`, `mb_strtoupper`,
  `mb_strtolower`, etc.) on user-entered text such as names — never `ucwords`,
  `strtoupper`, or `strtolower`, since names routinely contain accented Spanish
  characters. This applies to all PHP string manipulation in this codebase, not
  just PDF templates.

## Commands

Commands belong in `app/Console/Commands`.

Create or keep commands when:

- an operation is developer/admin initiated;
- a legacy data migration needs repeatable execution;
- a one-off migration is risky enough to require code review and repeatability.

Do not use commands as the only implementation of production workflows that
should be triggered from the app. Extract shared logic into services/jobs and
call those from the command.

## Adding a New Backend Feature

1. Pick the subapp owner.
2. Add the route in the correct route file.
3. Add the controller in the correct namespace.
4. Add request classes if there are writes.
5. Add or reuse models.
6. Add a service if there is workflow or calculation logic.
7. Add policies for protected model actions.
8. Add tests at the service or feature level.
9. Add/update frontend page and types if the feature has UI.
10. Document new patterns if this feature establishes one.
