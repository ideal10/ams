> **Superseded** by [docs/plans/ica-tax.md](plans/ica-tax.md) (approved 2026-12-17). Kept for history; follow the new plan.

# `Treasury\ICATax` Implementation Plan

Status: planning document — no implementation exists yet. This revises the
draft SRS at §12 of the ICA (`teso-industria.php`) Flow, Data & Integration
Report against this repo's actual conventions, closes that draft's open
questions, and adds a data-migration step the draft didn't have.

## Context

The source report (§1–§11: reverse-engineering `financiero/teso-industria.php`,
plus a draft SRS at §12) proposed a `Treasury\ICATax` module modeled on the
existing, already-migrated `Treasury\PropertyTax` module. §12.2 of that draft
put a new `Treasury\Taxpayer` model in AMS, sourced from financiero's
`terceros` table. §12.5 left three open questions unresolved, and the draft
had no data-migration step at all — it assumed a fresh-start domain model, the
way `PropertyTax` was built without importing legacy `tesoliquidapredial`
rows.

This plan makes three changes on top of that draft:

1. **`Taxpayer` is deferred further, not partially adopted.** No `Taxpayer`
   model is built in AMS at all. `terceros` stays a financiero-owned table,
   read live over the AMS↔financiero HTTP bridge — the same shape as the
   already-working `FinancieroTreasuryParameters` read-through, not a new
   local copy.
2. **A real data-migration step is defined.** Unlike `PropertyTax` (which has
   no import — see the research grounding below), ICA needs one: full
   historical import of every legacy `tesoindustria*` declaration into AMS's
   new schema.
3. **All three §12.5 open questions are resolved**, not carried forward, based
   on direct source verification (financiero source is present in this
   monorepo at `financiero/`, so these were checked against real code, not
   guessed).

Everything below supersedes the corresponding parts of §12 of the source
report; §1–§11 of that report (the reverse-engineering) still stand as-is and
are the reference for legacy behavior.

## Research grounding (verified against this repo, not assumed)

- **Bridge pattern to copy for taxpayer**: `App\Private\Services\Financiero\FinancieroApiClient`
  (`app/Private/Services/Financiero/FinancieroApiClient.php`) +
  `App\Private\Services\Financiero\Treasury\FinancieroTreasuryParameters`
  (same directory) is the exact, already-working template for "AMS reads live
  financiero data without owning a copy": a thin `get()/post()` HTTP client
  wrapped by a small service that merges results into a default-null array
  inside `try/catch (Throwable)`, so a financiero outage degrades rather than
  breaks the page. `docs/financiero-bridge.md` documents this as the sanctioned
  AMS→financiero pattern and explicitly says not to add new
  `Tenant::legacyDatabase()` call sites for it.
- **No existing bridge touches `terceros`** — confirmed by repo-wide grep. This
  is a net-new endpoint pair, not an extension.
- **`PropertyTax` has no legacy-data import.** `docs/property-tax-ams-migration-plan.md`
  is a *code*-migration plan (financiero pages repointed to call the AMS
  bridge live) — it never bulk-imports `tesoliquidapredial` rows into AMS's
  tenant schema. `app/Console/Commands/MigrateDFU.php` migrates AMS's own
  prior Laravel version, not financiero's MySQL. So ICA's data migration has
  no sibling to copy wholesale, but does have `MigrateDFU`'s connection
  mechanism to borrow directly: it does **not** use `Tenant::legacyDatabase()`
  — that mechanism relies on stored `legacy_database_credentials` and code
  paths that are dead (columns already dropped). Instead
  `configureSourceConnection()` takes explicit
  `--source-host/--source-port/--source-db/--source-user/--source-password`
  options, registers a **runtime** connection
  (`config(['database.connections.'.$this->src => $config])`), verifies it
  with `DB::connection($this->src)->getPdo()`, then queries it directly for
  the rest of the command. This is the only currently-valid pattern for a
  one-time/batch import in this codebase and is what ICA's import commands
  must use — not `Tenant::legacyDatabase()`, which must not be used anywhere,
  including migration code. `Tenant::legacyDatabase()` is dead code over
  already-dropped columns; `docs/data-tenancy-legacy.md`'s current "Legacy
  Database Access" section still describes it as sanctioned for
  migration/import code — that guidance is stale and should be corrected the
  next time that doc is touched.
- **`Concept`/`ConceptRate`/`ConceptRateFilter`/`ConceptCap`** (`app/Private/Models/Treasury/PropertyTax/`,
  formerly named `RateSetting`/`RateFilter`/`RateCap` before the property-tax
  rate model was split into a Concept identity + time-windowed `ConceptRate`)
  are structurally generic (code + tariff + divisor + validity window +
  filter/cap modifiers) but are hard-coupled to PropertyTax: fixed table names
  (`property_tax_concept*`), a PropertyTax-only `ConceptType` enum, and
  filter/cap callables keyed to property concepts (stratum, economic
  destination). Confirms open question #1 below.
- **`P13`/`P13B`**: confirmed a real bug by reading `financiero/teso-industria.php:1713`
  against four other financiero files that all use `codigo='P13'` consistently
  (`cont-industriaver-reflejar.php:958`, `teso-industria1.php:980`,
  `presu-recibocaja-reflejarppto.php:2013`,
  `presu-reflejarrecibosmasivo.php:1376`). `'P13B'` occurs exactly once in the
  whole codebase. Confirms open question #2 below.
- **Payment/reconciliation**: `App\Private\Models\Treasury\ElectronicPayment`
  already lives directly under `Treasury\` (table `electronic_payments`, no
  `property_tax_` prefix, polymorphic `payable()`) — genuinely shared today.
  `App\Private\Services\Treasury\PaymentReconciliationService::markPaid()/markUnpaid()`
  is meant to be the single "what does paid mean" service for every channel,
  but its private `propertyRecordsFor()` hard-codes `$payable->assessments()`
  and `PropertyRecord`. Confirms open question #3 below.

## 1. Taxpayer: financiero-only, bridge-read (replaces §12.2's `Taxpayer` row)

No `Treasury\Taxpayer` Eloquent model, no `taxpayers` table, no import of
`terceros` rows into AMS. Declarations reference a taxpayer by the same
natural key financiero already uses everywhere (`cedulanit`, per the source
report's §8 evidence that predial and ICA both key off it identically) —
`Declaration.taxpayer_identification_number` — a plain string column, not a
foreign key into an AMS table.

**New financiero-side endpoints** (`financiero/api/terceros.php` and
`financiero/api/terceros-search.php`), following `docs/financiero-bridge.md`'s
"Exposing a new financiero endpoint to AMS" checklist. The existing bridge
endpoints are one-file-per-purpose flat scripts with no path routing (e.g.
`treasury-parameters.php`), so — matching that convention exactly rather than
inventing REST-style sub-paths — this is two files, not one:
- Both start with `ams_require_inbound_token()`, matching `treasury-parameters.php`.
- `GET /terceros-search?q=...` — typeahead lookup by NIT/cédula or name
  (`CONCAT_WS`-based `LIKE` match against `nombre1/nombre2/apellido1/apellido2/razonsocial/cedulanit`,
  same predicate `tercerosgral-ventana05.php`'s modal iframe uses, capped at 20
  rows), for the taxpayer-picker UI that replaces that modal.
- `GET /terceros?cedulanit=...` — single-record fetch (identification, name,
  address, DANE geography, regime) for declaration view/PDF rendering.
- Legal-entity vs. natural-person display name is resolved via `tipodoc = '31'`
  (DIAN's standard NIT document-type code) → `razonsocial`, else the
  concatenated `nombre1/nombre2/apellido1/apellido2`, mirroring the
  `$row[11] == '31'` branch in `tercerosgral-ventana05.php`.

**New AMS-side service**, mirroring `FinancieroTreasuryParameters` exactly:
`App\Private\Services\Financiero\Treasury\FinancieroTaxpayer` with
`search(string $query): array` and `find(string $identificationNumber): ?array`,
each wrapping `FinancieroApiClient` calls in `try/catch (Throwable)` and
degrading to an empty result / `null` — never a fatal error — so a financiero
outage means "taxpayer name unavailable," not a broken declaration screen.

**Design note (perf, not blocking)**: list views (declaration search results)
that show multiple taxpayers will make one bridge call per row today, same as
how `FinancieroTreasuryParameters` is called per-render with no caching. Flag
this as a known cost; add a short-TTL cache or a bulk-lookup endpoint only if
it proves slow in practice — don't build it speculatively.

This changes FR-1 ("search the shared `Treasury\Taxpayer`") to: search
financiero's `terceros` via `FinancieroTaxpayer::search()`. FR-9 (retentions
waterfall) and FR-11/12 (voucher/payment posting, which reference `tercero` as
the counterparty) now carry `taxpayer_identification_number` through instead
of a local relation ID.

**§12.6 update**: the "app-wide `Party`/`ThirdParty` model" question from the
source report is now even further out of scope than that report framed it —
there's no AMS-owned `Taxpayer` at all to widen into a `Party` model. If
payroll/utilities/contracts are ever properly ported, that future work would
decide whether AMS needs its own party model at all, entirely independent of
ICA.

## 2. Data migration

**Scope boundary**: the implementation work here is the two Artisan commands
themselves (catalog import, declaration import) plus the reconciliation
report — not the act of running them against a real tenant's data. Actually
executing the migration (against staging, then each production tenant) is a
**manual, post-implementation operational step**, done once these commands
exist, are tested, and have been run with `--dry-run` and reviewed. It is not
part of a deploy pipeline or automated in any way — a human runs each command
by hand, reviews its output/log, and decides whether to proceed to the next
one. Treat "the commands exist and are correct" as the implementation
deliverable; "the data has been migrated for tenant X" is a separate, later,
manual checklist item per tenant.

Two migration passes, both connecting to financiero's MySQL exactly the way
`MigrateDFU::configureSourceConnection()` does — explicit
`--source-host/--source-port/--source-db/--source-user/--source-password`
options, a runtime-registered connection
(`config(['database.connections.ica_import' => [...]])`), verified with
`DB::connection('ica_import')->getPdo()` before anything else runs. **Not**
`Tenant::legacyDatabase()` — that mechanism must not be used at all; it
depends on dead code and columns already dropped from the schema. Both passes
also borrow `MigrateDFU`'s other conventions: `--dry-run`, `--batch-size`,
per-tenant execution, transactional per record, idempotent re-runs via a
legacy-id tracking column, and a dedicated import-log table
(`ica_declaration_import_log`, mirroring `dfu_migration_log`: legacy id,
target id, status, error detail, timestamp).

**Phase 1 — Catalog import** (prerequisite; small, run first):
- `codigosciiu` (all versions) → `EconomicActivity`.
- `tesoingresos_ica_det` → `Concept` (+ `ConceptRateFilter`/`ConceptCap` if any
  concept needs them — CIIU tariffs are flat percentages with a validity
  window, so likely no filters/caps are needed at all, unlike property tax's
  stratum/destination filters). This covers both the three primary rates
  (`ConceptType::COMMERCIAL/INDUSTRIAL/SERVICES`, keyed by
  `tesoingresos_ica.codigo` 01/02/03) **and** the avisos y tableros /
  sobretasa bomberil surcharge rates (`ConceptType::BILLBOARD/FIRE_DEPARTMENT`),
  which financiero nests under the same `codigo = '04'` bucket as unrelated
  GL account-mapping rows (`concepto` 'P11'/'P13'/etc., a voucher/reflejar
  concern excluded here) — discriminated by `concepto` sub-code '05'/'06'
  (confirmed at `teso-industria.php:774-801`, the automatic-mode avisos/
  bomberil branch). Every declaration needs these two surcharge rates, so
  they aren't deferrable the way the GL-mapping rows are.
- `tesosanciones` → `Sanction` catalog.
- Artisan command: `php artisan treasury:import-ica-catalogs {--dry-run}`.

**Phase 2 — Historical declaration import** (full history) — implemented,
`php artisan treasury:import-ica-declarations`:
- Source tables: `tesoindustria` (header — `id_industria`, `ageliquidado`,
  `tercero`, `tipcalculo`, `estado`), `tesoindustria_det` (the 1:1 financial
  roll-up: `industria`/`avisos`/`bomberil`/`formulario_id2x`/`formulario_id3x`
  columns, grounded against `teso-industria.php`'s INSERT statement and its
  `id36 = id36a + id36b + id36c` / `id38 = round(id35 - id36 + id37, -3)`
  assignments — confirming `formulario_id36`/`formulario_id37` are the
  aggregate discount/interest values, not a fourth component), `tesoindustria_gra`
  (taxable base, `formulario_id08`-`id19`), `tesoindustria_ciiu` (per-activity
  detail), `tesoindustria_san` (sanction lines). Withholding's
  `tesoindustriaretenciones_cab`/`_ppto` are deliberately out of scope for
  this pass — see Phase 4 below.
- Target tables: `ica_tax_declarations` + related detail tables (§4 below).
  Every financial value is carried through from `tesoindustria_det` unchanged
  rather than recomputed via `ICATaxCalculationService` — historical data's
  source of truth is what financiero actually charged, not what today's
  calculator would produce for the same inputs.
- Per declaration: resolves `EconomicActivity` by CIIU code (best-effort —
  `tesoindustria_ciiu` doesn't record which `codigosciiu.version` was in
  effect at declaration time, so this picks the highest-version match) and
  `Sanction` by `legacy_sanction_id`; carries `taxpayer_identification_number`
  through unchanged (no taxpayer resolution needed at import time — see §1);
  preserves `estado` as `SoftDeletes` (financiero's `estado = 'N'` — voided —
  imports as soft-deleted; `'S'`/`'P'` both import as active, since AMS has no
  local paid/pending status on `Declaration` — that's
  `PaymentReconciliationService`'s concern, Phase 5, not this import).
- Idempotent by `legacy_declaration_id`, chunked via `chunkById()` over
  `--batch-size`, filterable by `--from-year`/`--to-year` (both bound
  `tesoindustria.ageliquidado`, financiero's "Año Liquidar"). Every attempt is
  recorded in `ica_declaration_import_log` (mirrors `dfu_migration_log`: legacy
  id, target id, status, message, timestamp); a per-declaration failure is
  caught and logged without aborting the run.
- Covered by `tests/Private/Feature/ImportICADeclarationsCommandTest.php`
  (full import, voided → soft-deleted, dry-run, idempotency, year filtering).

**Phase 3 — Reconciliation** (required before any cutover) — implemented,
`php artisan treasury:reconcile-ica-declarations`:
- Per fiscal year: row counts (excluding legacy `estado = 'N'`, matching how
  imported voided declarations are soft-deleted and so already excluded from
  `Declaration::inYear()`) and `SUM(valortotal)` (legacy) vs. `SUM(total)`
  (AMS) are compared and rendered as a table; a non-matching year fails the
  command (exit 1) so it's script-friendly for a pre-cutover check.
  `--from-year`/`--to-year` default to legacy's `MIN`/`MAX(ageliquidado)` when
  omitted. Per-declaration spot-checking beyond this aggregate comparison is a
  manual step, not automated here.
- No automated financiero-side test framework exists (confirmed — no
  PHPUnit/Pest in `financiero/`), so this reconciliation has to be a
  standalone Artisan report/command, not a shared test suite.
- Covered by `tests/Private/Feature/ReconcileICADeclarationsCommandTest.php`
  (match, mismatch, voided-row exclusion).

**Cutover** (sequenced after this phase, not part of it): once AMS's
declaration screens exist and are verified against imported history,
financiero's `teso-industria.php` family gets rewritten file-by-file to call
the new AMS bridge, the same phased way `docs/property-tax-ams-migration-plan.md`
Workstream A did for predial (119 files, dead-code removal first, main
workflow next, cash-receipt family, reporting, teardown last). That
file-by-file rewrite is future work sized against the source report's §9
blast radius (65 files) — not attempted in this plan, which stops at "AMS
owns the data and can calculate/persist declarations correctly."

## 3. Closing the three §12.5 open questions

**Q1 — Generalize or fork `Concept`/`ConceptRateFilter`/`ConceptCap`?**
**Resolved: fork.** The PropertyTax classes are pattern-reusable but not
code-reusable (hardcoded table names, a PropertyTax-only type enum, filter/cap
callables tied to property concepts). Build parallel
`App\Private\Models\Treasury\ICATax\{Concept,ConceptRateFilter,ConceptCap}`
against new `ica_tax_concepts`/`ica_tax_concept_rate_filters`/`ica_tax_concept_caps`
tables, following the exact 7-step "Treasury Settings Implementation Rules"
checklist in `docs/treasury-property-tax.md` (model → scopes/traits →
controller under `App\Private\Http\Controllers\Treasury\ICATax` → pages under
`resources/js/private/pages/treasury/ica-tax-settings/...` → TS types → seed
data → tests). Given CIIU tariffs are flat percentage-of-income with just a
validity window (no stratum/destination-style filtering), `ConceptRateFilter`/
`ConceptCap` may end up unused for ICA at launch — build `Concept` first and
add filters/caps only if a real concept needs them. Unlike PropertyTax's
`Concept`, ICA's fork has not (yet) needed the identity/`ConceptRate`
time-window split — `value`/`applies_from_year`/`applies_to_year` still live
directly on ICA's `Concept` row, matching PropertyTax's pre-split shape. Adopt
the same split for ICA only if a real need for multiple concurrent-period
values per concept identity shows up; don't do it speculatively.

**Q2 — Is the `P13`/`P13B` mismatch intentional or a bug?**
**Resolved: confirmed bug.** Direct source comparison across 5 financiero
files shows `'P13'` is the canonical code everywhere except this one `switch`
case label in `teso-industria.php`. When the `P12`/`Withholding` anticipo
concept is ported into `Declaration`'s calculation/voucher logic, use the
correct code path (no `P13B` case) — don't carry the mismatch forward as
"legacy behavior to preserve." Note this as a one-line fixed-bug callout in
the eventual PR, since it's a deviation from the legacy screen's literal
(non-)behavior.

**Q3 — Own payment model or share predial's?**
**Resolved: share, with one generalization needed.**
`App\Private\Models\Treasury\ElectronicPayment` is already Treasury-wide
(unprefixed table, polymorphic `payable()`) — reuse directly, no changes.
`App\Private\Models\Treasury\PropertyTax\PaymentReceipt` (cash-desk receipts)
is structurally identical but PropertyTax-namespaced; move/generalize it to
`App\Private\Models\Treasury\PaymentReceipt` (table renamed from
`property_tax_payment_receipts` to `payment_receipts`, via a normal migration)
so ICA can use the same model instead of a duplicate.
`PaymentReconciliationService::propertyRecordsFor()` currently hard-codes
`$payable->assessments()->pluck('record_id')` against `PropertyRecord`. Fix:
replace the hard-coded lookup with a small contract
(`interface HasPaymentSyncTargets { public function paymentSyncTargets(): Builder; }`)
that `Assessment`'s owning model (`PropertyTax`'s `Property`/`PropertyRecord`
path) and ICA's future `Declaration` both implement, so the service stays the
single source of truth for "what does paid mean" without a PropertyTax-specific
branch. This is a small refactor of existing code, not new ICA-only code — do
it once, before ICA's payment integration lands, so ICA doesn't add a second
hard-coded branch next to the first.

## 4. Domain model (supersedes source report §12.2, minus `Taxpayer`)

| Model (`App\Private\Models\Treasury\ICATax\…`) | Table | Maps from legacy |
|---|---|---|
| `EconomicActivity` | `ica_tax_economic_activities` | `codigosciiu` |
| `Concept` / `ConceptRateFilter` / `ConceptCap` | `ica_tax_concept*` | `tesoingresos_ica_det` |
| `Declaration` | `ica_tax_declarations` | `tesoindustria` (+ `taxpayer_identification_number`, no local FK) |
| `DeclarationTaxableBase` | `ica_tax_declaration_taxable_bases` | `tesoindustria_gra` |
| `DeclarationActivityDetail` | `ica_tax_declaration_activity_details` | `tesoindustria_ciiu` |
| `Sanction` / `DeclarationSanction` | `ica_tax_sanctions` / `ica_tax_declaration_sanctions` | `tesosanciones` / `tesoindustria_san` |
| `Withholding` | `ica_tax_withholdings` | `tesoindustriaretenciones_cab` / `_ppto` |

Shared, reused as-is (no ICA-specific version):
`App\Private\Models\Treasury\ElectronicPayment`,
`App\Private\Models\Treasury\PaymentReceipt` (generalized per Q3),
`App\Private\Services\Treasury\PaymentReconciliationService` (generalized per
Q3).

## 5. Calculation service (follows `PropertyTaxCalculationService` split exactly)

`App\Private\Services\Treasury\ICATaxCalculationService` with the same
`calculate()` (unsaved preview, no DB writes) / `calculateAndPersist()`
(wrapped in `DB::transaction()`) split, delegating to stateless calculator
classes under `app/Private/Calculators/Treasury/ICATax/` (mirrors
`PropertyTaxCalculator`/`FiscalYearAssessmentCalculator`/`AssessmentDetailCalculator`)
that take DTOs in, return DTOs out, and never touch the DB — matching
`docs/treasury-property-tax.md`'s "Use `calculate()` for previews,
`calculateAndPersist()` when persisted records are required."

## 6. Financiero bridge — new endpoints needed (financiero → AMS direction)

Once `Declaration` CRUD exists in AMS, financiero will eventually call it the
same way it calls `PropertyTax` today (per the cutover note in §2). That
needs: new Sanctum abilities `ica-tax:read`/`ica-tax:write` (`config/auth.php`
— per `docs/financiero-bridge.md`, only add new ability strings when the
existing three don't fit, and coordinate with whoever mints financiero's
token), routes under the existing `financiero.` group prefixed `ica-tax`,
controllers under `app/Private/Http/Controllers/Api/Financiero/ICATax/`. This
is scoped for the cutover phase, not this plan's declaration-core phase —
listed here so the ability names are reserved and namespaced consistently
from the start.

## Phased rollout (mirrors the source report's §12.1 sequencing, now includes migration)

1. **Bridge + catalogs**: `terceros` read-through (§1), catalog import command
   (§2 Phase 1), `EconomicActivity`/`Concept` models + settings UI (§3 Q1).
2. **Declaration core**: `Declaration` + detail models, `ICATaxCalculationService`,
   staff CRUD pages (taxpayer picker calls `FinancieroTaxpayer::search()`
   instead of a local model picker), sanctions.
3. **Historical import — commands built, not yet run against real data**:
   the declaration import command (§2 Phase 2) and the reconciliation
   report/command (§2 Phase 3) are implemented and tested. Actually invoking
   them against staging or production tenant data happens manually,
   afterward, per the scope boundary in §2 — it is an operational step
   outside this implementation plan, not a phase-3 coding task.
4. **Withholding (Retenciones)**: reuses the already-existing financiero
   migration files noted in the source report §9 — most migration-ready
   sub-flow.
5. **Payment integration**: `PaymentReconciliationService` generalization
   (§3 Q3) lands here, shared by both PropertyTax and ICA from this point.
6. **Accounting voucher + reflejar posting, statutory reporting**: last, since
   these read downstream state that should be stable first (same reasoning
   the predial plan used).
7. **Cutover**: financiero's `teso-industria.php` family rewritten file-by-file
   to call the new AMS bridge (§2's cutover note) — separate, future-sized
   effort against the source report's 65-file blast radius.

## Verification

- Feature tests under `tests/Private/Feature/Api/Financiero/` for the new
  `terceros` bridge endpoints, authenticating as a real
  `FinancieroServicePrincipal` bearer token (not `Sanctum::actingAs()`) —
  matching the pattern in `tests/Private/Feature/PropertySearchControllerTest.php`,
  which is explicitly called out as having caught a real auth bug before.
- Unit tests for `ICATaxCalculationService`/calculator DTOs against known
  legacy calculation examples reconstructed from the source report's §4
  (automatic and manual `tpcalculo` paths, minimum-wage floor, per-concept
  discount/interest flags).
- The import commands themselves get automated test coverage (unit/feature
  tests against a seeded fake source connection) as part of implementation —
  that's what "the command is correct" means here. Running
  `php artisan treasury:import-ica-catalogs --dry-run` /
  `treasury:import-ica-declarations --dry-run` against a real tenant's legacy
  data, reviewing the reconciliation report, and eventually running without
  `--dry-run` is the separate manual operational step described in §2 — do
  not schedule or automate it as part of this implementation.
- `php artisan test --compact` for affected suites; `vendor/bin/pint --dirty --format agent`
  after any PHP changes, per this repo's standing conventions.
- Manually exercise the financiero-side taxpayer picker replacement and any
  bridge-dependent page against a running AMS instance, since financiero has
  no automated test framework (confirmed) — same caveat already documented in
  `docs/financiero-bridge.md` for every financiero-side bridge call.
