# AMS Internal Documentation

AMS means Accounting Management System.

This documentation is internal project documentation for developers working on
the proprietary AMS codebase. It is not written as an OSS README and it should
not try to sell the project. Its purpose is to keep implementation decisions
consistent while the 0.2 refactor is in progress.

The current branch is the 0.2 work-in-progress. The old 0.1 shape can be
inspected on `main`, but new work should follow the 0.2 architecture unless a
task is explicitly maintaining an unmigrated legacy area.

## Start Here

Spanish documentation is available under [`docs/es/`](./es/README.md) and covers
the same onboarding material for Spanish-speaking developers.

Read these files in order when joining the project:

1. [Project Orientation](./project-orientation.md)
1. [Architecture](./architecture.md)
1. [Setup Guide](./setup.md) — Sail, Linux manual, Windows WSL2
1. [Local Development Reference](./local-development.md)
1. [Naming and Language](./naming-and-language.md)
1. [Backend Guide](./backend-guide.md)
1. [Frontend Guide](./frontend-guide.md)
1. [Treasury and Property Tax](./treasury-property-tax.md)
1. [Treasury: ICA](./treasury-ica-tax.md)
1. [Document Management](./document-management.md)
1. [Internal Audit](./internal-audit.md)
1. [Quality Documents](./quality-documents.md)
1. [Data, Tenancy, and Legacy Systems](./data-tenancy-legacy.md)
1. [Financiero Bridge](./financiero-bridge.md)
1. [Testing and Verification](./testing-and-verification.md)
1. [Current State](./current-state.md)
1. [Refactor Changelog](./refactor-changelog.md)
1. [Gaps](./gaps.md)
1. [Deployment](./deployment.md)
1. [AI Agent Integration](./ai-agent-integration.md)
1. [Developer Checklists](./developer-checklists.md)

## Current Documentation Boundary

This `docs/` folder is the intended internal guide for the 0.2 direction. The
older `doc/` folder has been retired after its remaining useful notes were
migrated here.

When documentation and code disagree:

1. Prefer the current code.
2. Prefer this `docs/` folder for direction and conventions.
3. Update these docs when a new implementation pattern becomes authoritative.

## What This Codebase Is

AMS is a Laravel and Vue application for municipal or organizational financial
administration. The strongest current domain is treasury, specifically property
tax management:

- tenant and entity administration;
- citizen-facing property-tax search (Counter portal);
- internal tenant dashboards (Office portal);
- property records and owners;
- fiscal-year property tax assessment;
- rate settings, statutes, incentives, discounts, and interest;
- account statements, invoices, certificates, forgiveness, and payment flows;
- import and migration work from legacy systems.

The 0.2 refactor is not only a framework upgrade. It is also a product and code
architecture reset:

- split the application into Admin (central console) and the Office and
  Counter portals;
- move from mixed Spanish and 0.1 names to deliberate English domain names;
- isolate tenant-facing behavior from central/admin behavior;
- replace large legacy helpers with explicit models, settings, calculators,
  services, and workflow-specific controllers;
- keep old screens temporarily under `pages_` only when they have not yet been
  migrated.

## Non-Negotiable Direction

Do not add new 0.2 code to the old mixed 0.1 structure.

Use the Admin and portal boundaries:

- central platform operations (Admin) go in the top-level `app/Http`,
  `app/Models`, and `resources/js/admin`;
- tenant staff operations (Office) go in `app/Office` and `resources/js/office`;
- citizen-facing operations (Counter) go in `app/Counter` and
  `resources/js/counter`;
- shared frontend utilities go in `resources/js/shared`;
- cross-cutting Laravel infrastructure stays under `app/Http`, `app/Providers`,
  `config`, and top-level app support files.

Use the new domain language:

- `Treasury`, not `Tesoreria`;
- `Property`, not `Predio`;
- `PropertyRecord`, not `PredioInformacion` or `Avaluo`;
- `PropertyOwner`, not `PredioPropietario`;
- `Assessment` (`App\Office\Models\Treasury\PropertyTax\Assessment`), not ad
  hoc `Liquidacion` arrays for new work;
- `Invoice`, `AccountStatement`, and `ClearanceCertificate` (all namespaced
  under `Treasury\PropertyTax`, hence unprefixed — see
  `docs/naming-and-language.md`) for explicit documents and outcomes.

Legacy terms may still exist in code that has not been migrated. Do not copy
those names into new code unless the task is an explicit compatibility adapter.
