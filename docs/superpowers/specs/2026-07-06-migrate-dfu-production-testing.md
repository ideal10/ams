# MigrateDFU — Production-Readiness Testing Design

**Status:** Approved  
**Branch:** feature/ui  
**Spec date:** 2026-07-06

---

## Goals and non-goals

### Goals

- Prove that `migrate:dfu` preserves all v0.1 data and behavior faithfully in the v0.2 target database.
- Prove that a second (or any subsequent) run is a **strict no-op** for every business table: same rows, same column values, same ULIDs, same timestamps — zero writes to any business/data table.
- Prove that the source connection **never** receives a write statement.
- Enumerate and handle every edge case present in the real v0.1 data.

### Non-goals

- Performance tuning.
- Migrating tables the command deliberately skips. The following are currently out of scope and must be confirmed with the user before treating as bugs:
  - `predial_transactions` (payment ledger)
  - `cartera_predials` (debt positions — already handled by mass account-statement export)
  - `facturas_persuasivas` (persuasive notices — already separately scoped)

### Idempotency exemption

`dfu_migration_log` may accumulate new rows on re-runs. All other tables are covered by the strict no-op assertion.

---

## Authoritativeness hierarchy

When schema, code, and data disagree, resolve as follows:

1. **Real v0.1 MariaDB tenant DBs** (containers `ams-mariadb-1`, 8 databases) — ground truth for schema shape and data distributions.
2. **`../ams-main/database/schema/tenant-schema.sql`** + incremental migrations under `../ams-main/database/migrations/tenant/` — authoritative v0.1 intent; use to reason about columns that may not be in the base `schema.sql` but were added later.
3. **`../ams-main/app/Models/Tesoreria/`** — Eloquent models; authoritative for relationship cardinality, casts, and default values.
4. **`app/Console/Commands/MigrateDFU.php`** — current behaviour; only authoritative where layers 1-3 are silent or ambiguous.

Any three-way disagreement that cannot be resolved from these sources → **stop and ask the user** before writing tests or fixing code.

---

## Layer 1 — Schema fidelity audit

### Objective

Ensure the synthetic SQLite fixture in `createSourceSchema()` (test file) exactly matches the v0.1 source schema for every table the command reads.

### Process

1. Extract the full list of source tables the command reads (grep for `$this->source()->table(...)` and `DB::connection('dfu_source')->table(...)`).
2. For each table, extract the column list from `../ams-main/database/schema/tenant-schema.sql` and cross-apply all incremental tenant migrations to arrive at the final expected column set.
3. Compare the final expected column set against `createSourceSchema()` in the test file. Produce a three-way diff: **v0.1 truth ↔ test fixture ↔ command assumption**.
4. Fix the test fixture to match the v0.1 truth (types, nullability, defaults, missing/extra columns).
5. Run read-only profiling queries against all 8 real MariaDB tenant DBs via `information_schema` to identify columns present in some DBs but not others (capability drift). Each such column becomes a row in the edge-case matrix (Layer 4).
6. Any discrepancy between `schema.sql` and real DBs that cannot be explained as capability drift → flag to user before proceeding.

### Artifacts

- Annotated three-way diff table (included in the findings report).
- Updated `createSourceSchema()` in the test file (committed only after user approval of the findings report).

---

## Layer 2 — Strict no-op harness

### Objective

A single, generically reusable test assertion that mechanically catches any write to any business table on a second command run, regardless of the violation class (ULID rewrites, duplicate inserts, timestamp churn, resolver-computed values drifting with the migration date, etc.).

### Design

A helper method `assertSecondRunIsNoOp(array $options)` added to the test case (or a `MigrateDFUIdempotencyTrait` if shared with E2E scripts):

```
assertSecondRunIsNoOp(array $options):
  1. artisan('migrate:dfu', $options)              // first run
  2. $snapshot1 = captureBusinessTableSnapshot()   // after first run
  3. artisan('migrate:dfu', $options)              // second run
  4. $snapshot2 = captureBusinessTableSnapshot()   // after second run
  5. assertEquals($snapshot1, $snapshot2, detailed_diff_message)
```

`captureBusinessTableSnapshot()`:
- Discovers all tables in the tenant DB dynamically from the schema (not hardcoded), so future tables are automatically covered.
- Excludes `dfu_migration_log`.
- For each table: fetches all rows, all columns, ordered deterministically (primary key ascending, then all other columns).
- Returns `array<tableName, array<row>>`.

On assertion failure, the message shows the exact table, row index, and column that changed, making violations immediately identifiable without digging through logs.

### Integration

- Called in the main idempotency test (replaces the existing row-count-only check).
- Called at the end of every edge-case test that seeds data, to ensure edge-case fixes do not introduce their own violations.
- Invoked from the real-DB E2E runbook (Layer 5) as a post-second-run check.

### Known idempotency violations to fix (pending batch report approval)

The following violations are confirmed by code inspection. They are recorded here for the batch report; fixes go in `MigrateDFU.php` only after user sign-off:

| Location | Violation | Root cause |
|---|---|---|
| `createAssessmentsFromVigencias()` | Deletes all assessments for a document then re-inserts with new ULIDs each run | No skip-if-already-migrated guard; also re-inserts `property_tax_assessment_details` and `property_tax_assessments_documents` pivot rows |
| `attachAllStatuteLawCaps()` / `attachLawCaps()` | Inserts new `property_tax_rate_caps` rows every run | No duplicate guard on the pivot |
| `migrateUsers()` | `updateOrInsert(['username' => ...], ['id' => $ulid, ...])` overwrites the `id` column each run with a freshly-generated ULID | ULID generated before the upsert; `userIdMap` holds stale values on re-run |

---

## Layer 3 — Read-only source proof + hardening

### Proof (tests)

Register a `DB::listen` hook on the `dfu_source` connection in test `setUp()`. The listener records every executed SQL statement. At the end of each test (or in `tearDown()`), assert that no recorded statement is a write (anything other than `SELECT`, `PRAGMA`, `SHOW`, `SET`, or schema-introspection `DESCRIBE`/`EXPLAIN`).

This listener runs implicitly in all tests — no per-test opt-in required.

### Hardening (approval-gated — included in findings report)

Open source connections read-only at the driver level so a future code change cannot accidentally write to the source even if the test listener is bypassed:

- **MySQL/MariaDB source:** execute `SET SESSION TRANSACTION READ ONLY` immediately after the PDO connection is established in `configureSourceConnection()`.
- **SQLite source (tests):** open with `SQLITE_OPEN_READONLY` flag via PDO DSN attribute.
- **Central mode `dfu_central` connection:** same treatment.

---

## Layer 4 — Edge-case matrix from real data profiling

### Objective

Enumerate every situation in the real v0.1 data that the command must handle correctly, verify the command handles it, and write a targeted test for each.

### Profiling queries (run read-only against all 8 real MariaDB DBs)

| Dimension | Query intent |
|---|---|
| Null/empty distributions | Per column the command reads: count of NULL, count of empty string, count of non-null |
| `cancelado` × `deleted_at` | Cross-tabulate all four combinations for `factura_predials` and `estado_cuentas` |
| Duplicate `codigo_catastro` | Count predios sharing the same cadastral code |
| Distinct `tipo_documento` values | Full value set across all tenants |
| Distinct `tarifa_type` values | Full value set; anything outside expected set is an edge case |
| JSON shape variants | `factura_predials.data` and `estado_cuentas.data`: missing keys, `pague_hasta` date formats, empty `vigencias` arrays, year-keyed statement structure variants |
| Orphaned foreign keys | Predios with no `predio_informacion`, vigencias with no parent `factura_predial`, etc. |
| Statute year-coverage gaps | Years present in `factura_predials` but not covered by any `estatuto` |
| `tasa_por_mil` sentinels | Zero, negative, and abnormally large values |
| Capability-column presence | Which optional columns exist in which tenant DBs |
| `pague_hasta` date formats | All distinct formats: ISO, `d/m/Y`, Spanish text months, empty string, null |
| `norma_*` column variants | `norma_ambiental`, `norma_bomberil`, `impuesto_bomberil` — presence per tenant |
| `matricula_inmobiliaria` | Null rate and format variants |

### Matrix → tests

Every distinct situation found becomes a row in the findings report matrix:

```
| Situation | Real-DB evidence | Expected v0.2 outcome | Test name |
```

Situations where the correct v0.1-preserving behavior is not obvious from the v0.1 source code → **ask the user before writing the expected outcome**. No guessing.

Each matrix row becomes a targeted PHPUnit test seeded with the minimal fixture that exercises only that situation, plus `assertSecondRunIsNoOp()` at the end.

---

## Layer 5 — Real-DB end-to-end runs

### Objective

Validate the command against all 8 real production-shaped v0.1 databases.

### Runbook (repeatable script kept in scratchpad; procedure documented here)

For each of the 8 real v0.1 tenant databases:

1. **Create a disposable v0.2 tenant** — fresh DB, v0.2 schema migrated. Never touch existing `tenant_01k…` tenants.
2. **Run `migrate:dfu`** via Sail against the real MariaDB source (source DB stays read-only — verified via MariaDB `READ ONLY` session variable or a read-only DB user if available).
3. **Verify:**
   - `dfu_migration_log` contains zero warning-level entries.
   - Source↔target count reconciliation per entity: predios, propietarios, users, avaluos, assessments, invoices, statements, law caps.
   - Value spot-checks: a sampled predio's appraisal amount, owner name, invoice total, and computed `due_date` match the v0.1 source.
4. **Strict no-op check:** run the command a second time; compare full DB snapshots (excluding `dfu_migration_log`, ordering normalized) and assert identity.
5. **Drop the disposable tenant.**

Also run one **central mode** pass (`--central-db=ams`) against a set of disposable tenants, exercising the central code paths (tenant creation, domain assignment, credential resolution) that the PHPUnit suite exercises weakly.

### Success criteria

- All 8 tenants: zero migration warnings, count reconciliation passes, spot-checks pass, strict no-op passes.
- Central mode: all disposable tenants created and migrated without error.

---

## Findings, approval, and fix workflow

Phases execute in strict order:

| Phase | Work | Gating |
|---|---|---|
| **A — Audit** | Run schema fidelity diff (Layer 1) and data profiling (Layer 4) | — |
| **B — Harness** | Write no-op harness (Layer 2) and read-only listener (Layer 3); write edge-case tests from matrix; let tests that expose violations stay red (marked with `@group known-violation`) | — |
| **C — Report** | Produce single consolidated findings report: every violation, every edge-case gap, proposed fix for each | **User approves report items before Phase D** |
| **D — Fix** | Implement approved fixes in `MigrateDFU.php` test-first; each fix brings its red test green | Fix-by-fix; no batch amends |
| **E — E2E** | Run real-DB E2E runbook (Layer 5) | Passes all 8 tenants |
| **F — Verify** | Run full PHPUnit suite + E2E; verify against `superpowers:verification-before-completion` checklist | Green |

### Rules

- Tests are written freely in Phases A–B; no approval needed.
- Every change to `MigrateDFU.php` waits for Phase C approval.
- `vendor/bin/pint --dirty --format agent` after every PHP edit.
- Commits are atomic and conventional; no co-author trailer.
- Findings report is a markdown file committed to `docs/superpowers/specs/` before asking for approval.
