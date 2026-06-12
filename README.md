# AMS

AMS is a proprietary Accounting Management System for municipal and
organizational financial administration. The active branch is the 0.2 refactor,
which separates the application into Admin, Private, and Public subapps and
moves new code toward explicit English domain names.

The most mature domain is Treasury, especially property tax management:

- tenant provisioning and domain assignment;
- tenant-isolated staff dashboards;
- public property-tax search and payment-related flows;
- property records, owners, fiscal-year assessment, account statements,
  invoices, certificates, discounts, interest, and rate settings;
- migration support from legacy Financiero/DFU data where required.

This is not an open-source package. Treat this repository, its issues, and its
documentation as internal product work.

## Architecture

AMS is a Laravel 13 and Vue 3 application built with Inertia v3, Vite, MySQL or
MariaDB, Stancl Tenancy, Laravel Wayfinder, Sanctum, Pulse, Telescope, and
Sail-compatible local services.

The 0.2 codebase is organized by user surface:

- `app/Admin` and `resources/js/admin`: central platform operations.
- `app/Private` and `resources/js/private`: tenant staff workflows.
- `app/Public` and `resources/js/public`: citizen-facing tenant pages.
- `resources/js/shared`: frontend code that is genuinely safe across subapps.
- `routes/admin`, `routes/private`, and `routes/public`: subapp route files.

Do not use the legacy `ams-dfu/` or Financiero trees as application source
unless a task explicitly says to work on migration context.

## Internal Documentation

Start here before changing code:

- [docs/README.md](docs/README.md)
- [docs/project-orientation.md](docs/project-orientation.md)
- [docs/architecture.md](docs/architecture.md)
- [docs/refactor-playbook.md](docs/refactor-playbook.md)
- [docs/naming-and-language.md](docs/naming-and-language.md)
- [docs/backend-guide.md](docs/backend-guide.md)
- [docs/frontend-guide.md](docs/frontend-guide.md)
- [docs/testing-and-verification.md](docs/testing-and-verification.md)
- [docs/local-development.md](docs/local-development.md)

When code and docs disagree, current code is runtime truth and `docs/` is the
intended 0.2 direction. Update internal docs when a new implementation pattern
becomes authoritative.

## Requirements

- PHP compatible with `composer.json` (`^8.2`); current local/deploy containers
  target PHP 8.4.
- Composer 2.
- Node.js compatible with the Vite toolchain; local containers use Node 22.
- npm.
- MySQL/MariaDB for the primary application database.
- Valkey/Redis-compatible cache service for local parity.
- Optional: Docker with Laravel Sail-style services.

## Local Setup

Install dependencies:

```bash
composer install
npm install
```

Create the local environment file and application key:

```bash
cp .env.example .env
php artisan key:generate
```

Configure `.env` for your local database, then run migrations:

```bash
php artisan migrate
```

Run the app and frontend:

```bash
php artisan serve
npm run dev
```

If your team uses Sail for local development, start the services through the
project Sail command and run the same Artisan/npm commands inside the
application container.

Create an admin user when needed:

```bash
php artisan app:create-admin-user
```

Tenant routes must be tested through a configured tenant domain or subdomain.
Do not validate tenant behavior only on a central domain.

## Development Commands

Run the full PHPUnit suite:

```bash
php artisan test --compact
```

Run a focused test file:

```bash
php artisan test --compact tests/Private/Unit/TreasuryCalculationTest.php
```

Format changed PHP files:

```bash
vendor/bin/pint --dirty --format agent
```

Build frontend assets:

```bash
npm run build
```

Run the Vite dev server:

```bash
npm run dev
```

## Contribution Workflow

See [CONTRIBUTING.md](CONTRIBUTING.md) for branch expectations, architecture
boundaries, verification requirements, and pull request guidance.

## Security

See [SECURITY.md](SECURITY.md) for internal vulnerability handling and private
reporting expectations.
