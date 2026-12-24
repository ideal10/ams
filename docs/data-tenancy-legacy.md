# Data, Tenancy, and Legacy Systems

AMS is multi-tenant. Data placement is one of the easiest places to create a
serious bug, so new developers should understand central data, tenant data, and
legacy data before implementing features.

## Tenancy Model

Tenant model:

- `app/Models/Tenant.php`.

The tenant model extends Stancl Tenancy's base model and implements
`TenantWithDatabase`.

The central tenant row keeps only platform data: `name`, `is_active`,
timestamps and the `data` JSON (legacy database credentials, the Financiero API
token, the v0.1 id). The entity's own business data lives in the tenant
database (see "Entity settings" below). During the tenant-settings rollout the
old business columns (`department`, `entity`, `identification_number`,
`identification_type`, `slogan`, `address`, `email`, `website`, `phone_number`,
`bank_account`, `payroll_operator`, `persuasive_invoice_template`) still exist
on `tenants`, unread, until the cleanup migration drops them.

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

- Office users (`office_users`);
- Counter users (`counter_users`);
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

### Entity settings

The entity's business data and payment settings have a copy in each tenant
database as well as in the central database. Which copy is read, and where it
is edited, follows the per-tenant feature `tenant-settings` (off by default,
switched with `tenants:feature`). Every write lands in both copies, so the
flag can be turned on and back off at any time.

- `entity_settings` (model `App\Office\Models\EntitySetting`, morph alias
  `entity_setting`): a single row with the legal name printed on documents
  (`entity`, distinct from the display name on the central `entities` row),
  department, tax identification, contact details, the debit `bank_account`,
  the `payroll_operator` and the `persuasive_invoice_template`
  (`EntitySetting::COLUMNS`, the same columns as on the central `tenants`
  row).
  - Read with `EntitySetting::current()`: the central `tenants` row's
    columns while the flag is off (a read-only copy that refuses to save),
    the tenant row once it is on. `EntitySetting::stored()` is always the
    tenant row.
  - Write with `EntitySetting::write()`: it saves the tenant row, and the
    model copies the changed columns to the central row. A central edit
    (Admin's tenant form) is copied into the tenant row by `Tenant`. A new
    tenant gets its row from `SeedEntitySettings`, starting from the central
    columns, legal name defaulting to the entity name.
  - Edited in Admin's tenant form while the flag is off. Once it is on, the
    tenant form keeps only the name and domains and entity staff edit the
    data in Office (`office.authorization.entity_settings.*`, 404 while the
    flag is off). The persuasive invoice layout keeps its own Office page
    either way, and Financiero writes the payroll operator through its API.
  - PDF templates receive it as `$entitySettings` through a `pdf.*` view
    composer. Inertia pages get it as `entity.settings`: Counter only the
    public identity and contact fields (`EntitySetting::PUBLIC_ATTRIBUTES`),
    Office all of them.
- The PDF letterhead logo and signature are files, not columns: the tenant's
  `storage/app/private/{logo,signature}.{png,jpg}`, read by
  `TreasuryLogoHelper`/`TreasurySignatureHelper`. They are uploaded on Admin's
  tenant form while the flag is off and on the Office entity settings page
  once it is on.
- Payment settings: Admin edits the central `electronic_payment_settings` rows
  (`App\Models\ElectronicPaymentSetting`, with `tenant_id`) either way. Every
  save, delete and restore is copied into the tenant's own
  `electronic_payment_settings` table under the same id (no `tenant_id`; read
  through `App\Office\Models\Treasury\EntityElectronicPaymentSetting`).
  `ElectronicPaymentService` reads the central rows while the flag is off and
  the tenant copy once it is on.

The tenant migration `copy_central_settings_into_the_tenant_database` fills
the tenant copies from the central values when `tenants:migrate` runs (every
tenant, inactive included). It is idempotent and never overwrites a value the
tenant already has, tolerates a tenant with no central row, and payment
settings keep their ids, timestamps and soft deletes. Later central edits
reach the tenant copy through the dual write, so turning the flag on needs no
extra step. Dropping the central columns and table is a later release, once
every tenant has the flag on.

Tenant databases also hold the authorization tables (`roles`, `permissions`,
`model_has_roles`, `model_has_permissions`, `role_has_permissions`, created by
`2026_10_13_150000_create_permission_tables.php`, with ULID model keys) and the
tenant `activity_log`. The central database has its own `activity_log` for
central models.

Tenant schema migration:

- `database/migrations/tenant/2026_06_02_000000_create_tenant_schema_tables.php`.

Office and Counter routes are tenant-aware through the `tenancy` middleware
group. Their web groups also run `EnsurePortalIsEnabled`, which answers 404
when the tenant has no central `entities` row, the entity is inactive, or
that portal is switched off (APIs are not gated).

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

Schema changes are added as new incremental migrations (central in
`database/migrations`, tenant in `database/migrations/tenant`) so databases that
already ran a master migration can be upgraded in place; the two master
migrations stay as the baseline. The Telescope and Pulse
package migrations are separate and stay as they are.

## Seeders and Factories

Current seeders:

- `AdminSeeder`;
- `TenantSeeder`;
- `DatabaseSeeder`;
- `Office/Treasury/PropertySeeder`;
- `Office/Treasury/PropertyTaxSeeder`.

Current factory direction:

- Office factories under `database/factories/Office/Models`
  (including `OfficeUserFactory` and the Treasury subtree);
- Counter factories under `database/factories/Counter/Models`
  (including `CounterUserFactory`);
- central factories (`AdminUserFactory`, `TenantFactory`, `DomainFactory`,
  `EntityFactory`, `EntityLevelFactory`) at the root of `database/factories`;
- Office Treasury factories for property and settings models, including
  `StatuteFactory` (the legacy `EstatutoFactory` and
  `EconomicDestinationCodeFactory` were removed).

Use factories in tests instead of hand-building arrays in every test. When
adding a new factory, mirror the model's namespace under
`database/factories/<Portal>/Models/...` (central models stay at the root).

## Counter Data Exposure

Counter routes run under tenancy, but they are not staff routes. They should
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
`$this->redactor->redact($data)` in the Counter controller before sending the
response. Redaction is automatically active on Counter routes via the
`RedactPiiOnCounterRoutes` middleware and a no-op elsewhere, so Office/Admin
code never needs to opt out. See `gaps.md` §5 for the full mechanism and its
one known limitation (it isn't automatic — a new controller must remember to
call `redact()`).

If a Counter page needs property data, prefer a public DTO/resource/transformer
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

v0.1 roles are not imported (v0.1 users could do everything): imported
`office_users` receive the `super_admin` role, so tenants restrict them from the
Office UI afterwards.

### The `dfu:` namespace

The `dfu:` Artisan namespace collects the commands, tools and utilities that move
**Financiero** data into AMS. It no longer deals with v0.1 data. New tooling of
this kind goes here (`dfu:<domain>`), reads the Financiero database read-only,
writes through AMS models idempotently (keyed by Financiero's own ids or
consecutives), and supports `--dry-run` and `--tenant`.

| Command | Moves |
|---|---|
| `dfu:property-tax-agreements` | Financiero payment agreements, installments, payments (abonos) and authorized invoices. The old name `migrate:dfu-property-tax-agreements` still works. |
| `dfu:quality` | Processes, quality documents and their files ([Quality Documents](./quality-documents.md)). It reads through Financiero's `api/` because of the files, and notes there that AMS owns the processes. |

Once an entity's tenant exists, its Financiero data is brought over with the
`dfu:` commands.

### `migrate:dfu` (retired)

**Retired on 2026-12-06.** Every v0.1 tenant has been migrated, and no more need
migrating. The command is hidden from `artisan list` and warns when run; it is
kept only for reference and emergency re-runs of an already-migrated tenant. The
notes below describe how it worked.

```bash
vendor/bin/sail artisan migrate:dfu \
  --central-db=<v0.1 central database> --source-host=<host> --source-user=<user> --source-password=<password>
```

- **Modes.** `--central-db` migrates every v0.1 tenant (`--only-v1-tenant=<uuid>` limits it to one);
  `--tenant=<v0.2 id> --source-db=<v0.1 tenant database>` migrates one already-created tenant.
  `--remigrate` / `--remigrate-all` drop and recreate the tenant database(s) first (asks for
  confirmation, or `--force`); the v0.1 source is validated before anything is dropped.
- **The source is only read.** Point the command at a copy of the v0.1 databases, with a user that cannot
  write. The source connection runs in a UTC session. A v0.1 tenant's source database name comes from the
  `tenancy_db_name` stored in its central row; `--source-db-prefix` is only a fallback.
- **Safe to re-run.** Every table is written by natural key and keeps its ids (users, properties, records,
  assessments, settings), so a second run changes no row count and no id. Owners and assessment details are
  replaced per property / assessment because nothing references them, so their ids are new. `dfu_migration_log`
  only grows; each run tags its rows with a `run_id`. Only one run can be active at a time (a cache lock).
- **Before the first run.** Always pass `--tenant` for a single tenant (without tenancy the command refuses to
  run, so it can never write into the central database). Inside Sail the source host is `mariadb`, not the
  default `127.0.0.1`. Prefer the `DFU_SOURCE_PASSWORD` environment variable to `--source-password`, which is
  visible in the process list. `--dry-run` reads the source and exercises every section without writing, but it
  needs a tenant that already exists. `--continue-on-error` keeps going after a failed section;
  `--copy-legacy-credentials` copies each v0.1 tenant's Financiero credentials (off by default);
  `--batch-size` sets the rows per chunk. Suggested order for staging: `--dry-run`, the real run, then read
  `dfu_migration_log` (`WARN` means migrated with warnings; each one is explained in its `message`).
- **Result and exit code.** A central run prints one line per tenant (`OK`, `WARN`, `FAILED`, `SKIPPED`)
  and `--json=<path>` writes the same data. Exit code `0` is clean, `2` means everything migrated but warnings
  were logged (`dfu_migration_log`), `1` means a section failed or a tenant failed or was skipped. A failure
  in one tenant never stops the others.
- **Timestamps.** v0.1 wrote Bogota wall-clock time until the server migration of 2025-03-04/05, true UTC
  until 2026-05-08, and Bogota wall-clock again from 2026-05-09. Event timestamps are converted by the era
  they fall in; an invoice that proves a different offset through its own `pague_hasta` uses that one. IGAC
  business dates (owner records) are kept as dates. Deadlines (`due_date`, clearance `valid_until`) are stored as
  the end of the Bogota day.
- **Conversions that are not 1:1** (decided with the owner): settings deleted in v0.1 are imported inactive;
  the national interest discount applies from the year v0.1 put it in force and is chosen by the calculation
  year; invoices cover only the vigencias v0.1 flagged `selected`; the administrative charge is kept out of the
  assessment totals; payment history is imported for reference only and never changes paid status; persuasive
  notices are imported staff-only without a due date, prior-years summary, barcode or administrative charge;
  clearances and forgiveness keep their v0.1 numbers; the law caps carry the exempt destinations (`R`, `S`)
  in their values so a different list is a data edit.

## Data Change Checklist

Before changing database shape:

1. Is this central or tenant data?
2. Does the table already exist in the schema migrations?
3. Is the primary key integer or ULID?
4. Is soft delete behavior required?
5. Do factories need updates?
6. Do seeders need updates?
7. Do TypeScript types need updates?
8. Does Counter receive this model anywhere?
9. Does legacy import mapping need updates?
10. Is there a migration path for existing tenant databases?
