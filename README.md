# AMS

![PHP](https://img.shields.io/badge/PHP-8.6-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![Vue](https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white)
![Inertia](https://img.shields.io/badge/Inertia-v3-9553E9?logo=inertia&logoColor=white)
![TypeScript](https://img.shields.io/badge/TypeScript-6-3178C6?logo=typescript&logoColor=white)
![MariaDB](https://img.shields.io/badge/MariaDB-latest-003545?logo=mariadb&logoColor=white)
![License](https://img.shields.io/badge/license-Proprietary-red)

AMS is a proprietary Accounting Management System for municipal and
organizational financial administration. The active branch is the 0.2 refactor,
which separates the application into the Admin central console and the Office
(tenant staff) and Counter (citizen) portals, and moves new code toward
explicit English domain names.

The most mature domain is Treasury, especially property tax management:

- tenant provisioning, domain assignment, and entity management;
- tenant-isolated staff dashboards (Office);
- citizen property-tax search and payment-related flows (Counter);
- property records, owners, fiscal-year assessment, account statements,
  invoices, certificates, discounts, interest, and rate settings;
- migration support from legacy Financiero/DFU data where required.

This is not an open-source package. Treat this repository, its issues, and its
documentation as internal product work.

## Architecture

AMS is a Laravel 13 and Vue 3 application built with Inertia v3, Vite,
MariaDB, Stancl Tenancy, Laravel Wayfinder, Sanctum, Pulse, Telescope, and
Sail-compatible local services.

The 0.2 codebase is organized by user surface:

- top-level `app/Http`, `app/Models` and `resources/js/admin` — Admin, the
  central platform console.
- `app/Office` and `resources/js/office` — Office portal, tenant staff workflows.
- `app/Counter` and `resources/js/counter` — Counter portal, citizen-facing
  tenant pages.
- `resources/js/shared` — frontend code that is genuinely safe across Admin and
  the portals.
- `routes/admin`, `routes/office`, and `routes/counter` — route files per
  surface.

Do not use the legacy `ams-dfu/` or Financiero trees as application source
unless a task explicitly says to work on migration context.

## Local Setup

See **[docs/setup.md](docs/setup.md)** for full instructions:

- [Laravel Sail (Docker)](docs/setup.md#option-a-laravel-sail-docker-recommended)
- [Manual — Linux](docs/setup.md#option-b-manual-linux)
- [Manual — Windows (WSL2)](docs/setup.md#option-c-manual-windows-wsl2)

## Internal Documentation

Start here before changing code:

- [docs/README.md](docs/README.md) — documentation index
- [docs/project-orientation.md](docs/project-orientation.md)
- [docs/architecture.md](docs/architecture.md)
- [docs/naming-and-language.md](docs/naming-and-language.md)
- [docs/backend-guide.md](docs/backend-guide.md)
- [docs/frontend-guide.md](docs/frontend-guide.md)
- [docs/treasury-property-tax.md](docs/treasury-property-tax.md)
- [docs/deployment.md](docs/deployment.md)

Spanish documentation: [docs/es/README.md](docs/es/README.md)

When code and docs disagree, current code is runtime truth and `docs/` is the
intended 0.2 direction. Update internal docs when a new implementation pattern
becomes authoritative.

## Development Commands

```bash
# Run the full test suite
php artisan test --compact

# Run a focused test
php artisan test --compact --filter=PropertyTaxCalculationTest

# Format PHP files
vendor/bin/pint --dirty

# Build frontend assets
npm run build

# Vite dev server
npm run dev
```

## Contribution Workflow

See [CONTRIBUTING.md](CONTRIBUTING.md) for branch expectations, architecture
boundaries, verification requirements, and pull request guidance.

## Security

See [SECURITY.md](SECURITY.md) for internal vulnerability handling and private
reporting expectations.
