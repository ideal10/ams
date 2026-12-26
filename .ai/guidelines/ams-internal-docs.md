# AMS Internal Context

This repository is AMS, a proprietary Laravel and Vue application for municipal
and organizational financial administration. The active branch is the 0.2
refactor. Treat `docs/` as the internal project guide for architecture,
language, and migration direction.

## Read Internal Docs Before Changing Code

Before making code changes, read the most relevant internal documentation:

- Start with `docs/README.md` and `docs/project-orientation.md` for product
  scope, repository boundaries, and current branch state.
- Use `docs/architecture.md` for Admin, Private, Public, tenancy, and frontend
  ownership boundaries.
- Use `docs/naming-and-language.md` before renaming, moving, or translating
  legacy concepts. See `docs/refactor-changelog.md` for historical v0.1→v0.2
  decisions. Migration classification guidance lives in `docs/developer-checklists.md`.
- Use `docs/backend-guide.md`, `docs/frontend-guide.md`, and
  `docs/testing-and-verification.md` for implementation and verification
  conventions.
- Use `docs/treasury-property-tax.md` before changing Treasury or PropertyTax
  behavior.
- Use `docs/data-tenancy-legacy.md` before changing tenant schema, legacy data
  access, migrations, imports, or DFU-related integration.
- Use `docs/ai-agent-integration.md` before changing Laravel Boost, MCP
  configuration, `.ai/guidelines`, or generated agent files.

When code and docs disagree, prefer current code for runtime truth, prefer
`docs/` for intended 0.2 direction, and update docs when a new implementation
pattern becomes authoritative.

## Project Direction

- New 0.2 code should use English domain names.
- Keep legacy Spanish terms only in explicit compatibility adapters, importers,
  or unmigrated legacy areas.
- Respect subapp boundaries: Admin for central platform behavior, Private for
  tenant staff behavior, Public for citizen-facing behavior, and Shared for
  cross-subapp frontend utilities.
- Do not use `ams-dfu/` as an application source tree; treat it as migration
  context unless the task explicitly says to work there.
- Prefer focused, atomic commits when asked to commit changes, using
  Conventional Commits messages (`type(scope): summary`).
- Do not add a `Co-Authored-By` trailer to commit messages.

## Reuse Before Writing

- Before writing new code, search for code that already does the same job and
  reuse or extend it.
- Two code paths that do the same thing must share one abstraction. Copies
  drift apart: one gets a fix or a rule change and the other keeps the old
  behavior.
- KISS: write the simplest thing that works; add no abstraction for a need
  that does not exist yet.
- DRY: keep one source of truth for each rule, format, or lookup.
- Single responsibility: each class or function has one reason to change.

## Release Tagging

- Release tags use CalVer only: `YYYY.M.N` (for example `2026.12.6`), where `N`
  is a counter that restarts each month. To bump, find the newest CalVer tag
  with `git tag --sort=-creatordate` and increment it.
- IGNORE every `v*` tag (`v0.1.x` and similar). They are a retired scheme, not
  the latest release, and must never be used to pick or create a new tag.
- Never create a new `v*` tag.

## Schema Direction

The database schema is represented by migrations, not SQL snapshot dumps:

- central schema:
  `database/migrations/2026_06_02_000000_create_central_schema_tables.php`;
- tenant schema:
  `database/migrations/tenant/2026_06_02_000000_create_tenant_schema_tables.php`.

Those two files are the baseline schema. Make schema changes as new incremental
migrations (`database/migrations` for central, `database/migrations/tenant` for
tenant) rather than editing the baseline files, so databases that already ran
the baseline can be upgraded in place.

Use `database-schema` when the Laravel Boost MCP server is available. Otherwise
read the migration files directly before changing models, factories, seeders, or
tenant data flows.
