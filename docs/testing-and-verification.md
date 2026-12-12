# Testing and Verification

The 0.2 branch currently has test directories for Admin and the Office and Counter portals,
but test coverage is incomplete because the refactor is in progress. New work
should improve coverage around the changed behavior instead of waiting for a
full testing overhaul.

## Test Structure

Target test placement:

- `tests/Admin/Feature`;
- `tests/Admin/Unit`;
- `tests/Office/Feature`;
- `tests/Office/Unit`;
- `tests/Counter/Feature`;
- `tests/Counter/Unit`;
- `tests/Site/Feature`;
- `tests/Site/Unit`.

Site tests that check the HTML search engines receive use
`Tests\Site\Concerns\RendersWithSsr`: it starts the real SSR bundle
(`bootstrap/ssr/ssr.js`) on port 13799 and skips the test when the bundle has
not been built (`npm run build`). Its `siteHref()` gives a path as the pages
link it (Wayfinder bakes the domain in: `//localhost/nosotros`).

Use `tests/TenantTestCase.php` when a test needs tenant context. This is the
single tenant-aware base class; the earlier `TestTenantCase` has been removed
and all Office unit tests now extend `TenantTestCase` instead of the plain
`TestCase`.

## Running Tests in One Checkout

The main checkout is both the dev environment and the test environment. The dev
server can stay up while tests run.

- `just test <file>` or `just test --filter=<name>`: a focused run.
- `just test-all`: the whole suite in parallel.
- `just test-bridge`: AMS and the real Financiero together, on throwaway databases.
  Not part of `test-all`; run it after changing what crosses the bridge.
- `just test-build`: rebuild the assets the Site tests read, after changing
  frontend code or routes.

Runs share the test databases, the SSR ports and the storage fakes, so these
recipes hold a lock and a second run waits for the first. People and agents that
work on the checkout at the same time should use them instead of calling
`artisan test`, and should not edit the same files or switch branches.

## What to Test First

Prioritize tests around:

- property tax calculation;
- date and month applicability rules;
- interest and discount interactions;
- public data exposure;
- tenant route access;
- payment webhook idempotency and signature validation;
- import/migration mapping;
- tenant provisioning and domain behavior.

Lower priority:

- simple Vue display-only pages;
- pure Bootstrap layout;
- trivial CRUD index pages with no business logic.

## Calculator Tests

Property tax calculators and calculation orchestration should have direct unit
or integration tests.

Test cases should cover:

- no applicable statute;
- one applicable statute;
- current fiscal year incentive discount;
- previous fiscal year no incentive discount;
- interest start year and month;
- missing interest rate;
- applicable and non-applicable rate filters;
- duplicate rate setting type;
- parent rate settings;
- minimum value behavior;
- interest discount behavior;
- deterministic calculation from explicit `CalculationContext` objects;
- persistence of assessment and details.

Do not rely only on controller tests for calculation correctness.

## Tenant Test Isolation

`TenantTestCase` provisions one tenant database per test process (the first
test that needs it) and, after every test, truncates the tables that test
wrote to and restores the rows the tenant migrations seed (permission
catalog, default roles). Parallel workers each get their own central database
(`DatabaseTruncation`) and their own tenant database, which is dropped when
the process ends.

Consequences when writing tests:

- do not rely on tables being dropped or altered between tests: a test that
  drops a tenant table is detected and the database is re-provisioned for the
  next test, which is slow;
- a test that deletes the tenant is also detected and the next test gets a new
  tenant database;
- do not add `RefreshDatabase` to a `TenantTestCase` subclass.

## Tenant Tests

Tenant tests must verify that the tenant database is active before querying
tenant models.

For route tests:

- use a tenant domain/subdomain that triggers tenancy middleware;
- create tenant data in the tenant context;
- avoid accidentally using central connection factories for tenant models.

For Admin tests:

- assert central routes do not require tenant initialization;
- assert tenant management changes central data and domains correctly.

## Counter Data Tests

Counter tests should check both behavior and absence of sensitive data.

Examples:

- property search returns expected public fields;
- property detail does not expose tenant credentials;
- owner data is censored or limited as intended;
- soft-deleted/internal records are not exposed unless explicitly required.

## Payment Tests

Payment provider tests should cover:

- transaction creation;
- expected amount calculation;
- provider payload shape;
- redirect route;
- webhook signature verification;
- idempotent repeated webhooks;
- failed/declined states;
- tenant-specific provider configuration.

Provider tests should not require live network calls. Use fake payloads and
mock provider clients when needed.

The current entry point for electronic-payment tests is
`tests/Office/Unit/ElectronicPaymentServiceTest.php`. Add new provider
behaviors there or in a sibling file under `tests/Office/Unit` rather than
in a controller test.

## Document Generation Tests

Property tax document generation has dedicated coverage at
`tests/Office/Unit/PropertyTaxDocumentGenerationTest.php`. Update or extend it
when changing `PropertyTaxDocumentGenerationService` or adding a new tax
document type.

## Import Tests

Import tests should cover:

- valid row mapping;
- invalid row reporting;
- duplicate handling;
- rollback or partial failure behavior;
- legacy field conversion to new names;
- import result summaries.

## Frontend Verification

For frontend changes:

- run `npm run build` before merging when assets or types change;
- manually check the relevant Inertia page in the correct portal (or Admin);
- verify route names resolve through Wayfinder;
- verify text and table columns fit expected Spanish UI;
- verify Counter pages do not show staff/admin controls.

## Visual Regression

`tests/Visual` holds a Playwright suite that screenshots every Admin, Private
and Public page at 1440, 768 and 390 px and compares it with the committed
baselines in `tests/Visual/__screenshots__`. It is separate from PHPUnit and is
the guard for the Bootstrap to Tailwind conversion.

- `just visual-build` builds assets, `just visual-prepare` recreates the
  `ams_visual` and `tenant_visual` databases (fixed faker seed, sequential ULIDs,
  frozen clock from `.env.visual`), and `just visual-serve` serves the app on
  `:8123` with `APP_ENV=visual`.
- `just visual` runs Playwright in the pinned `mcr.microsoft.com/playwright`
  container (host network), so fonts and rendering match local and CI. External
  requests such as Google Fonts are blocked.
- `just visual-update` accepts the current rendering; commit the changed PNGs
  deliberately and only when the visual change is intended.
- Add a page to `tests/Visual/support/pages.ts`. Paths may use `{property}`-style
  placeholders resolved from `tests/Visual/.fixtures.json`, written by
  `VisualSeeder`.
- `ideal10*` specs capture the standalone ideal-10.com app (the target the
  ported Site and Admin must match) from a scratch clone pinned to commit
  `e5b6208` (one checkout per commit in `.visual/ideal10-<commit>`):
  `just visual-ideal10-prepare`, then `just visual-ideal10-serve`. From a
  worktree, set `IDEAL10_REPO` to the ideal-10.com checkout. Baselines are named
  `ideal10-{site,auth,admin}-*`; the seed adds a content-editor role, a user with
  a temporary password (the `temporary-password` page signs in as them), contact
  messages and a published data policy with an open draft.
- Capture only the ideal-10.com pages without the AMS visual server: run the
  setup project for its sign-ins first, then the viewports without dependencies:
  `tests/Visual/run.sh --project=setup --grep "ideal-10"`, then
  `tests/Visual/run.sh --no-deps --project=desktop --project=tablet --project=mobile ideal10.spec.ts`
  (add `--update-snapshots` when the pinned commit moves).
- `site.spec.ts` screenshots the Site as AMS serves it (central host, content
  from `VisualSiteSeeder`, the same rows as the ideal-10.com seed) and compares
  it with the `ideal10-site-*` baselines. It skips itself under
  `--update-snapshots`, so `just visual-update` never overwrites the ideal-10.com
  targets with AMS's rendering.
- `admin.spec.ts` screenshots the Admin as AMS serves it (pages in
  `support/admin-pages.ts`) and compares the ported pages with the
  `ideal10-admin-*`/`ideal10-auth-*` baselines; AMS-only Admin pages (entity
  levels, payment settings, Financiero bridge) and `/entidades` have their own
  `admin-*`/`site-entities` baselines. Run `just visual-prepare` and serve on
  `:8123`, then `tests/Visual/run.sh --project=setup --grep "admin sign-in" --workers=1`
  and `tests/Visual/run.sh --no-deps --project=desktop --project=tablet --project=mobile admin.spec.ts`.
  Like `site.spec.ts`, the ideal-10 comparisons skip under `--update-snapshots`.
- Re-run the prepare recipes before each comparison: signing in writes audit
  rows, so the audit pages only match on a freshly seeded database.
- `office-property-picker.spec.ts` (desktop project only) opens the property
  picker from the invoice and account statement listings, checks that the
  dialog is wider than tall and fits 1366×768 and 1920×1080, and that picking a
  property opens its create page. It needs only the "private sign-in" setup:
  `tests/Visual/run.sh --project=setup --grep "private sign-in"`, then
  `tests/Visual/run.sh --no-deps --project=desktop office-property-picker.spec.ts`.
- Not covered yet: screens that need Financiero or legacy data (payroll sheet
  creation) or debug mode (calculation debug), and records that have no factory
  (invoices, agreements, assessments), which show their empty states.

## Backend Verification Commands

Useful commands:

```bash
php artisan test --compact --parallel
```

The full suite runs in a few minutes in parallel; a serial run takes hours
because most tests need a tenant. Run a single file or filter serially.

```bash
php artisan test --compact tests/Office/Unit/ElectronicPaymentServiceTest.php
```

Run `tests/Admin/Feature`, `tests/Admin/Unit` and `tests/Site` as separate
processes (`php -d memory_limit=2G vendor/bin/phpunit <dir>`): the whole of
`tests/Admin` in one process crashes PHP at `MorphMapTest`.

```bash
php artisan test --compact --filter=PropertyTaxDocumentGenerationTest
```

```bash
./vendor/bin/pint
```

```bash
composer dump-autoload
```

```bash
npm run build
```

Run the smallest meaningful set locally. If a command cannot run because the
local environment lacks a service, document that in the PR or final handoff.

## Manual Verification Checklist

For a migrated feature:

1. Visit the correct portal (or Admin) URL.
2. Confirm the route uses the correct middleware group.
3. Confirm the page uses the correct layout.
4. Confirm route helpers resolve.
5. Confirm data comes from the correct database connection.
6. Confirm create/update/delete flows flash messages correctly.
7. Confirm Counter pages do not expose Office-only fields.
8. Confirm soft-deleted state behaves as expected.
9. Confirm no old `pages_` page is still referenced accidentally.
10. Confirm tests or manual notes cover the risky behavior.
