# Contributing to AMS

AMS is proprietary internal software. Contributions should be tied to product
work, migration work, maintenance, or explicit technical cleanup.

## Before You Change Code

Read the relevant internal docs first:

1. [docs/README.md](docs/README.md)
2. [docs/project-orientation.md](docs/project-orientation.md)
3. [docs/architecture.md](docs/architecture.md)
4. [docs/refactor-changelog.md](docs/refactor-changelog.md)
5. [docs/naming-and-language.md](docs/naming-and-language.md)
6. [docs/testing-and-verification.md](docs/testing-and-verification.md)

For Treasury or Property Tax work, also read
[docs/treasury-property-tax.md](docs/treasury-property-tax.md). For tenant
schema, imports, legacy data, or DFU-related work, read
[docs/data-tenancy-legacy.md](docs/data-tenancy-legacy.md).

## Architecture Rules

- Use Admin for central platform behavior.
- Use Private for tenant staff behavior.
- Use Public for citizen-facing tenant behavior.
- Use Shared only for stable cross-subapp frontend utilities.
- Keep new 0.2 code in English domain language.
- Keep legacy Spanish names only in explicit compatibility adapters, imports,
  external schemas, or unmigrated legacy areas.
- Do not add new application code to `ams-dfu/` unless the task explicitly says
  to work there.

## Backend Expectations

- Place controllers under the owning subapp namespace.
- Keep business workflows, calculations, imports, and integrations out of
  controllers when they need reuse or focused tests.
- Use form requests for non-trivial writes.
- Use policies or gates for protected actions.
- Inspect migrations or database schema before changing models, factories,
  seeders, or tenant data flows.

## Frontend Expectations

- Keep pages in the owning subapp tree:
  `resources/js/admin`, `resources/js/private`, or `resources/js/public`.
- Do not import Private code into Public or Admin, or Public code into Private
  or Admin.
- Use `resources/js/shared` only for domain-neutral components, composables,
  plugins, and types.
- Use Wayfinder-generated route/action helpers instead of hardcoded backend
  URLs when wiring frontend code to Laravel routes.

## Verification

Every change needs programmatic verification. Prefer the smallest command that
proves the change:

```bash
php artisan test --compact tests/Path/To/Test.php
```

For PHP style fixes:

```bash
vendor/bin/pint --dirty --format agent
```

For frontend build changes:

```bash
npm run build
```

Document commands run in the pull request. If a relevant check cannot be run,
state why.

## Pull Requests

Pull requests should include:

- a concise summary of what changed;
- the owning surface: Admin, Private, Public, Shared, or Infrastructure;
- related issue or task links;
- screenshots for UI changes;
- migration notes for schema, tenant, import, or deployment behavior;
- exact verification commands and results.

Keep pull requests focused. Avoid mixing unrelated refactors, product changes,
and documentation rewrites unless they are required for the same task.

## Documentation

Root docs should orient developers. Internal implementation direction belongs
under `docs/`.

Only update docs when the change establishes or alters an authoritative pattern.
Do not add generic documentation files for temporary notes.
