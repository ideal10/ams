# Plan: Property Data Health & Repair (Admin subapp)

## Status

| Milestone | State |
|---|---|
| 1. Foundation (migration, `RowWriter`, `RepairRunner`, `RevertRunner`, gate, history, overview shell) | Done on `feat/property-data-health` (commit `992fa1c`) |
| 2. Read-only scan and findings UI for all categories | Done on `feat/property-data-health` |
| 3. Simple fixes (owner main/order/total/type, text cleanup, property type, trims, restore) | Done on `feat/property-data-health` |
| 4. Record version dedupe and timestamp corrections | Done on `feat/property-data-health` |
| 5. Merge wizard, property inspector, hard-delete of empty/soft-deleted properties | Pending |

Deviations from the plan as first written (the text below is kept as approved):
- **Preview is a dry run.** `RepairAction` has no `preview()`; a preview is `apply()` executed in a rolled-back transaction (`RepairRunner::preview`), so it cannot drift from what is applied. The confirmation token is a hash of the previewed changes, and applying is refused if the data moved on since.
- **Admin copy is English.** The existing admin screens are English, so the pages say "Property data health", not "Salud de datos".
- **`AdminUser` is central-only.** It has no connection of its own and cannot be loaded while tenancy is initialized, so controllers read the admin user before entering `$tenant->run()`. Admin identity is stored in `property_repair_runs`, since the activity-log causer resolves to the staff guard inside a tenant.
- **Checks are data-driven, not one class each.** `SqlCheck` (one query) and `TextScanCheck` (reads values in PHP) are configured in `Checks/{Property,Record,Owner,Text,Timestamp,Integrity}Checks.php`; `CheckRegistry` lists them. 26 checks ship in M2.
- **Dismissals (M3).** A dismissal hides a finding by check and subject id, with the reason, admin and a fingerprint of the evidence; the dismissed list flags `changed_since` when the row has changed, instead of silently re-showing it. Restoring is one click. Text findings are identified as `{row id}:{column}`.
- **Repairs shipped in M3:** `owners.set-main`, `owners.renumber-order`, `owners.recount-total`, `owners.set-type`, `owners.edit-fields`, `records.set-property-type`, `properties.clean-registration`, `properties.restore`, and four text modes (`text.clean`, `text.decode-mojibake`, `text.convert-latin1`, `text.set-value`). `RepairCatalog::offers()` maps each check to its repairs; checks without repairs can only be reviewed or dismissed. Review is a panel under the finding: options (none pre-selected), preview, reason and typed token.
- **Repairs shipped in M4:** `records.keep-newest` (moves assessments, carries paid/settled state, soft-deletes the other versions), `timestamps.shift`, `timestamps.set-value`, `timestamps.snap-business-date`, `timestamps.align-updated`, `timestamps.align-deleted`. An owner's `created_at` is a business date, so a shift or typed value that changes its day or leaves midnight is refused. Fiscal-year edits are deliberately not offered (risky: assessments carry their own year). A soft-delete stamp is excluded from the confirmation token so a preview stays valid when applied later.
- **Still deferred from M2:** two integrity checks: `years` JSON naming years with no record, and mutation effects pointing at missing rows.
- **Case-sensitive enum check.** The tenant collation is case-insensitive, so `owners.invalid-type` compares with `BINARY`; a plain `NOT IN` missed `CC` in capitals, which the PHP enum rejects. Padded text is detected with `CHAR_LENGTH` for the same PAD SPACE reason.
- Foundation tests live in `tests/Admin/Feature/PropertyHealth/` and assert admin Inertia pages with `component(..., false)`, because Inertia does not look in the admin pages path.

## Context
Property data in tenant DBs carries errors from the DFU migration, IGAC imports and legacy timezone eras (soft-deleted/duplicate properties, properties with no owners or records, several `is_main` owners, mojibake / invalid UTF-8, shifted timestamps, owners that exist but do not list, etc.). Today nothing detects or repairs them (no merge/dedupe/repair code exists; only `MigrateDFU::runIntegrityChecks` at migration time and `treasury:inspect-property-mutation`, read-only).
Goal: a dev-admin-only UI (central Admin subapp, NOT tenant staff) to **scan, understand, preview, and optionally correct** property data per tenant. Corrections are strictly opt-in, per finding. Everything applied is snapshotted and revertible.

## Decisions already made with the user
- **Access:** any logged-in admin (`admin` guard), but every apply needs a typed confirmation + a required reason. No new roles. Route the write actions through one `Gate::define('repair-tenant-data')` (returns true for admins) so a role can be added later without touching controllers.
- **Execution:** preview, then apply in ONE DB transaction. A complete JSON snapshot (before + after, every touched row incl. dependents) plus an edit log is stored so each run can be reverted.
- **Merge:** re-point all dependents to the surviving property, then **hard-delete the emptied duplicate** (no soft-delete tombstone).
- **Principle:** never force fixes. Each finding is classified Blocking / Warning / Info, and the reviewer may Apply a fix, Dismiss (with reason), or leave it.

## Architecture
- Admin-owned code under `app/Admin/` (docs/architecture.md allows cross-tenant maintenance in Admin when explicit). Reuse Private models (`Property`, `PropertyRecord`, `PropertyOwner`, `PropertyMutation*`) but **read raw values** (see UTF-8 note).
- Tenant access: follow `FinancieroBridgeController::checkConnectivity` (`tenancy()->initialize($tenant)` ... `finally tenancy()->end()`); load central models (`Tenant`, `AdminUser`) BEFORE initializing. Route-bound `{tenant}` (ULID).
- Routes in `routes/admin/web.php` under `admin/tenants/{tenant}/property-health/...` (`auth:admin`). New sidebar item + per-tenant "Salud de datos" action in `resources/js/admin/layouts/Default.vue` / `tenants/Index.vue`.
- Backend modules (`app/Admin/Services/PropertyHealth/`):
  - `Checks/*` — one class per check implementing `PropertyCheck`: `key()`, `category()`, `severity()`, plain-language `explanation()` (what it is, why it matters, what the app does today, safe to ignore?), `count()`, `findings(page, filters)`, `proposals(Finding): RepairAction[]`.
  - `Repairs/*` — one class per fix implementing `RepairAction`: `preview(params): RepairPreview` (before/after rows, rows touched per table) and `apply(params, RowWriter)`.
  - `RowWriter` — the only write path: each insert/update/delete goes through `DB::table()` and records before/after JSON in the snapshot table (exact, model-event-free, so revert is byte-identical).
  - `RepairRunner` — validates reason + confirmation, opens transaction, `lockForUpdate` on affected properties, runs action, writes run + snapshot rows, rolls back everything on any error.
  - `RevertRunner` — replays snapshots in reverse; refuses (shows diff) when a touched row changed since `after`, unless the reviewer explicitly overrides per row.
- New tenant migration (incremental, never edit the baseline): `property_repair_runs` (ulid, admin_id, admin_name, action_key, reason, summary JSON, status applied|reverted, reverted_at/by), `property_repair_snapshots` (run_id, table, row_id, op created|updated|deleted, before JSON, after JSON), `property_repair_dismissals` (check_key, subject_type, subject_id, fingerprint, reason, admin). Dismissal fingerprint = hash of the finding's data, so it reappears if the data changes.
- Audit: the causer resolver in `AuthServiceProvider.php` returns the *private* guard once tenancy is initialized, so admin writes would log `source=system`. Identity is therefore stored in `property_repair_runs` and passed via `AuditContext::scope(['admin_id','admin_name','repair_run_id','reason'])` (`app/Models/Concerns/AuditContext.php`); also write one `activity()` entry per run.
- UTF-8 note: invalid bytes break Eloquent/JSON serialization (whole page 500s). Scanners must select text columns as `HEX()`/`CAST(... AS BINARY)` and validate with `mb_check_encoding` in PHP; never serialize raw model rows for flagged columns.
- Dependent discovery: build the "what references a property/record/owner" list from `information_schema.KEY_COLUMN_USAGE` (so new FK tables are covered) plus a hand-maintained list for non-FK refs (`property_mutation_lines.property_id`, `property_mutation_effects.subject_*` morph, `property_tax_assessments.assessable_*`, `property_records.settled_by_*`, `activity_log.subject_*`). A test fails when an FK column is missing from this set.

## Check catalog (each is independent; reviewer chooses)
**Properties**
- Soft-deleted properties (should not exist). Fix options: restore; hard-delete if no dependents; merge into a live twin.
- Duplicate properties: same cadastral code after normalization (trim / case / NBSP / control chars) — DB UNIQUE only stops exact matches; also same `registration_number` under different codes (Info, "possible duplicate"). Fix: Merge wizard.
- Cadastral code oddities: not 25 chars, surrounding whitespace, non-digits. Fix: trim (collision-checked) or manual edit.
- No records / no owners / neither (hides property from `whereHas` searches). Fixes: dismiss, or hard-delete only when completely empty and unreferenced.
- `registration_number` blank string -> null; whitespace.
**Records**
- Several live versions in one fiscal year (code tolerates it; Warning). Fix: keep newest, soft-delete older **after** re-pointing assessments (as `PropertyMutationApplier::repointAssessments`), or dismiss (legit IGAC history).
- DFU placeholder records (`address=''`, zero areas): Info only.
- `property_type_id` dangling (no real FK) or inconsistent with cadastral prefix; `economic_destination_id`/code mismatch. Fix: derive from prefix (extract DFU's private `propertyTypeIdFromCadastralPrefix` into a shared helper).
- `fiscal_year` 0 / out of range; `paid_at` in the future; `paid_at` and `settled_at` contradictions.
**Owners**
- More than one `is_main` per (property, year); zero `is_main` where owners exist; duplicate `order`; duplicate document within a year. Fix: choose the main owner / renumber `order` in a preview table (lowest-order default is only a suggestion).
- `total` null/mismatch vs actual count (Info; DFU writes null).
- `identification_type` not castable to `IdType` (breaks the owner listing for the whole page). Fix: dropdown mapped via `IdType::fromIgac` / legacy map.
- Blank name/number; placeholder document `0` (Info); owner years with no record year and vice versa; years outside range.
- Properties whose owners are all soft-deleted.
**Text / encoding** (owners.name, records.address, cadastral_code, registration_number, mutation line text)
- Invalid UTF-8; mojibake patterns (`Ã±`, `Ã©`, `Â`, U+FFFD); control chars / NBSP / double spaces / padding. Fix options per row: mojibake decode, strip/trim, or manual edit with live preview.
**Timestamps**
- Business dates (owner `created_at`) not at 00:00:00; `updated_at < created_at`; `deleted_at < created_at`; future timestamps; era-boundary clusters (rows written near the 2025-03-05 and 2026-05-09 `LegacyTimestamps` cut-offs, hour-of-day histogram showing +5h shifts). Heuristic only: UI shows the evidence, fixes are "shift selected rows by N hours" or "snap to date", always previewed, never automatic. Owner/record `fiscal_year` changes are flagged Risky (assessments carry their own year; owner year is derived from `created_at`).
**Integrity (report-only unless trivially safe)**
- Documents with null/missing property; assessments whose record is deleted; mutation effects pointing at missing rows; `years` JSON naming years with no record.

## Merge wizard (duplicate properties)
1. Pick survivor (side by side: records/owners/documents counts, newest year, created dates, soft-delete state).
2. Plan: per-table list of rows to re-point with counts (records, owners, invoices, authorized invoices, account statements, agreements, persuasive invoices, clearance certificates, forgiveness, exemptions, mutation lines, mutation effects subjects).
3. Conflicts, decided per fiscal year: records -> keep both versions (default, deletes nothing) or keep newest only; owners -> keep survivor's set / loser's set / keep both (then flags `is_main` issue).
4. Preview, then confirm (reason + typed cadastral code). Apply: re-point all, verify zero remaining references via the dependent list, hard-delete the emptied loser, all in one transaction. Revert recreates the loser with its original ULID from the snapshot.
Never hard-delete a `property_records` row with live assessments (FK cascades to assessments/details).

## UI flow (clarity first)
1. **Tenant overview** `/admin/tenants/{tenant}/property-health`: scorecards grouped by category, each with count, severity chip (Blocking/Warning/Info), "scanned at"; scans run on demand per check (deferred props, skeleton while loading) because tables are large.
2. **Check page**: plain-language explainer panel (what / why it matters / what the app does today / OK to ignore?), filterable paginated findings table with the raw evidence, dismissed toggle.
3. **Finding drawer**: radio list of options with the recommended one pre-labelled but never pre-selected, "Do nothing", "Dismiss with reason"; "Preview" shows a before/after diff and rows-touched per table; "Apply" opens a confirm modal (reason required, type a shown token).
4. **Property inspector** `/property-health/properties/{id}`: one property's records, owners, documents and every flagged issue, with links into fixes and the merge wizard.
5. **History** `/property-health/runs`: every run with admin, reason, summary, snapshot viewer and Revert (preview, conflict diff, confirm).
No "fix all" button; bulk apply only on an explicit multi-selection of one check, previewed as one run.
UI follows existing admin patterns: `resources/js/admin/layouts/Default.vue`, `shared/components/{Table,Filters,Modal,Alert,FlashMessages,pagination/*}`, copy language matching existing admin screens (verify), Wayfinder imports from `@/actions/App/Admin/...`, no imports from `@/private/*`.

## Milestones (each shippable, atomic commits, no tag bump unless asked)
1. Foundation: migration, `RowWriter`, `RepairRunner`, `RevertRunner`, gate, history page, nav + tenant overview shell.
2. Read-only scan + findings UI for all categories (no writes).
3. Simple fixes: owner `is_main`/`order`/`total`/type, text cleanup, property type derivation, trims, restore.
4. Record version dedupe + timestamp corrections.
5. Merge wizard + property inspector, plus hard-delete of empty/soft-deleted properties.
Also update docs (`docs/backend-guide.md` / `docs/data-tenancy-legacy.md`, plus the `docs/es` mirror) and note the DFU quirk below.

## Known source bugs surfaced (not fixed by this plan)
- `MigrateDFU::migratePredios` lets a soft-deleted duplicate cadastral code overwrite the winner (`updateOrInsert`), which can flip a live property to deleted.
- IGAC cancellation deletes owners by document across all years.
- `IgacMutationApplier` is not transactional per line.

## Verification
- Tests (PHPUnit, `vendor/bin/sail artisan test --compact`, per file): admin tests extend `TenantTestCase` and request central admin routes with the central host (verify the host override); `AdminUser::factory()` with guard `admin`.
  - Each check: detects seeded bad rows, ignores clean rows, respects dismissals (and un-dismisses when data changes).
  - Each repair: preview equals applied result; failure mid-run rolls back and writes no run row; reason/confirmation missing -> 422; guest -> redirect to login.
  - Revert: byte-identical restoration of snapshot rows; conflict detection when a row changed after apply.
  - Merge: every FK dependent re-pointed (test enumerates `information_schema` FK columns), loser hard-deleted only when empty, revert recreates it.
  - Invalid-UTF-8 fixtures: seed via `_binary` literals with relaxed `sql_mode` in the test session, since strict utf8mb4 rejects them.
  - Run Pint (`vendor/bin/sail bin pint --dirty --format agent`) after PHP edits; Vue type-check/build via `vendor/bin/sail npm run build`.
- Manual: Sail up, log in at the admin domain, open a seeded tenant, scan, apply one fix, confirm the history entry and Revert; check the tenant property page (e.g. the `id=0` owner case) before/after.
