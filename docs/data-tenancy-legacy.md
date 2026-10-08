# Data, Tenancy, and Legacy Systems

AMS is multi-tenant. Data placement is one of the easiest places to create a
serious bug, so new developers should understand central data, tenant data, and
legacy data before implementing features.

## Tenancy Model

Tenant model:

- `app/Models/Tenant.php`.

The tenant model extends Stancl Tenancy's base model and implements
`TenantWithDatabase`.

Current tenant fields include:

- `name`;
- `department`;
- `entity`;
- `identification_number`;
- `identification_type`;
- `slogan`;
- `address`;
- `email`;
- `website`;
- `phone_number`;
- `bank_account`;
- payment processor config arrays;
- test payment processor config arrays;
- legacy database credentials.

Tenants have domains through Stancl Tenancy's `HasDomains`.

## Central Database

Central data belongs to the platform, not to a specific tenant database.

Central examples:

- tenants;
- tenant domains;
- admin users;
- central auth/session/support tables as configured.

Central schema migration:

- `database/migrations/2026_06_02_000000_create_central_schema_tables.php`.

Admin routes operate on central data by default.

## Tenant Databases

Tenant data belongs to a specific municipality/organization.

Tenant examples:

- private users;
- public users;
- properties;
- property records;
- property owners;
- property tax settings;
- assessments;
- invoices;
- account statements;
- electronic payments (`electronic_payments` table, backed by the
  `ElectronicPayment` model);
- raw payroll sheets.

The central database additionally holds `electronic_payment_settings`, which
stores provider configuration for the electronic payment services.

Tenant schema migration:

- `database/migrations/tenant/2026_06_02_000000_create_tenant_schema_tables.php`.

Private and Public routes are tenant-aware through the `tenancy` middleware
group.

## Tenant Initialization

The `tenancy` middleware group:

- prevents access from central domains;
- initializes tenancy by subdomain.

Tenancy bootstrappers make these tenant-aware:

- database;
- cache;
- filesystem;
- queue.

Do not query tenant models from central/admin routes unless the feature
explicitly initializes tenancy or performs a cross-tenant operation.

## Tenant Lifecycle

`TenancyServiceProvider` wires tenant lifecycle events.

On tenant creation:

- create tenant database;
- migrate tenant database;
- seeding is currently commented out.

On tenant deletion:

- delete tenant database.

In production, these pipelines should be queued.

When changing tenant provisioning, verify:

- tenant database naming;
- migration paths;
- whether tenant seeders should run;
- domain creation;
- cleanup on delete.

## Database Naming

Tenant database names use:

- prefix: `tenant_`;
- tenant id;
- suffix: empty by default.

The tenant ID generator is `App\UlidGenerator`.

ULIDs (`char(26)`) are used in tenant primary keys for tenants, properties,
property records, property owners, statutes, and other property-tax domain
models. Do not assume all IDs are integers — check the migration before adding
a foreign key or join condition.

## Legacy Database Access

`Tenant::legacyDatabase()` creates a connection using:

- base `database.connections.legacy` config;
- tenant-specific `legacy_database_credentials`;
- a dynamically generated connection name.

Use:

```php
$tenant->usingLegacyDB(function ($db) {
    // read from legacy database
});
```

Rules:

- use legacy connections only in migration/import/adapters;
- close legacy connections after use;
- convert legacy records into 0.2 models as early as possible;
- do not pass legacy database rows directly to Vue pages;
- do not mix old table names into new service APIs.

## Schema Migrations

The 0.2 schema is represented by migrations instead of SQL snapshot dumps.

Use these migrations to understand and modify table shape:

- central: `database/migrations/2026_06_02_000000_create_central_schema_tables.php`;
- tenant: `database/migrations/tenant/2026_06_02_000000_create_tenant_schema_tables.php`.

The previous dump files included Laravel's own `migrations` table and
migration-history rows. Those are intentionally omitted from application
migrations because Laravel creates and manages that table.

During conversion, `property_tax_assessments.record_id` was normalized to
`char(26)` because it references `property_records.id`, which is ULID-backed in
the current schema and models.

Schema changes are edited directly into these two master migrations; the
project squashes instead of stacking incremental migration files (no SQL
snapshot dumps either). Databases that already ran a master migration are not
changed by editing it, so rebuild them (central `migrate:fresh`, tenant
databases recreated) or apply the change by hand. The Telescope and Pulse
package migrations are separate and stay as they are.

## Seeders and Factories

Current seeders:

- `AdminSeeder`;
- `TenantSeeder`;
- `DatabaseSeeder`;
- `Private/Treasury/PropertySeeder`;
- `Private/Treasury/PropertyTaxSeeder`.

Current factory direction:

- Admin factories under `database/factories/Admin/Models`;
- Private factories under `database/factories/Private/Models`
  (including `PrivateUserFactory` and the Treasury subtree);
- Public factories under `database/factories/Public/Models`
  (including `PublicUserFactory`);
- Tenant and Domain factories at the root of `database/factories`;
- Private Treasury factories for property and settings models, including
  `StatuteFactory` (the legacy `EstatutoFactory` and
  `EconomicDestinationCodeFactory` were removed).

Use factories in tests instead of hand-building arrays in every test. When
adding a new factory, mirror the model's namespace under
`database/factories/<Subapp>/Models/...`.

## Public Data Exposure

Public routes run under tenancy, but they are not staff routes. They should
expose only public-safe fields.

Be careful with:

- owner identification numbers;
- owner full names;
- soft-deleted records;
- internal notes;
- payment processor metadata;
- tenant credentials;
- legacy raw data.

For owner identification numbers and names specifically, use
`App\Services\PiiRedactor` — tag the model field with
`HasPiiFields::piiFields()` (see `PropertyOwner` for the precedent) and call
`$this->redactor->redact($data)` in the Public controller before sending the
response. Redaction is automatically active on Public routes via the
`RedactPiiOnPublicRoutes` middleware and a no-op elsewhere, so Private/Admin
code never needs to opt out. See `gaps.md` §5 for the full mechanism and its
one known limitation (it isn't automatic — a new controller must remember to
call `redact()`).

If a Public page needs property data, prefer a public DTO/resource/transformer
over direct model serialization.

## Imports and DFU Migration

DFU migration work may exist under:

- `ams-dfu/`.

Use it as a source for migration behavior, not as a permanent application
layer.

Expected import architecture:

1. Read legacy source.
2. Validate source structure.
3. Map source fields to new domain concepts.
4. Write new tenant models.
5. Store import result and per-row details.
6. Report failures without leaving partial silent state.

Current target models:

- `PropertyDataImportResult`;
- `PropertyDataImportResultDetail`;
- `Property`;
- `PropertyRecord`;
- `PropertyOwner`;
- settings models as needed.

## Data Change Checklist

Before changing database shape:

1. Is this central or tenant data?
2. Does the table already exist in the schema migrations?
3. Is the primary key integer or ULID?
4. Is soft delete behavior required?
5. Do factories need updates?
6. Do seeders need updates?
7. Do TypeScript types need updates?
8. Does Public receive this model anywhere?
9. Does legacy import mapping need updates?
10. Is there a migration path for existing tenant databases?
