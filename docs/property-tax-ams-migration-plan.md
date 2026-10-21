# Plan: AMS as sole property-tax authority + financiero-side contabilidad endpoint

## Context

`financiero` (legacy PHP treasury app) and `ams` (Laravel v13, sibling app) are mid-migration: property-tax data is meant to live only in AMS's `Property`/`Assessment`/`AssessmentDetail`/`AccountStatement`/`Agreement`/`AuthorizedInvoice` models, reached through `financiero/ams/PropertyTax.php`. A prior audit found **131 financiero files touch predial tables, but only 12 (9%) are on the AMS bridge** — the rest still run raw SQL against three coexisting generations of local storage (legacy `teso*predial*` tables, an interim `predios`/`predio_*` mirror, and the current AMS API). This plan finishes that migration, deletes the dead/duplicate files found along the way, and — separately — restores a capability that was dropped when AMS's payment models were rewritten: writing accounting entries into financiero after an electronic property-tax payment is approved. That used to happen via AMS reaching directly into financiero's MySQL database (`tenant()->financieroDB()`); this plan rebuilds it as a financiero-side HTTP endpoint that AMS calls, matching the bridge pattern already used elsewhere (`forgiveness-vouchers.php`).

Two independent workstreams: **(B) the contabilidad bridge** (pure gap today, no dependency on A) and **(A) the full predial migration + cleanup** (119 files, phased). Do B first since it's small and self-contained; A is the long-running effort.

**Status as of 2026-08-17**: a session covering native AMS Inertia UI for the Agreement/Authorized-Invoice/Abono domains (not originally scoped in this doc — see A.2), the Gen-1→AMS backfill command, Workstream B's AMS-side pieces, and (in a follow-on pass, in the `financiero` submodule itself on a new branch `feat/native-agreements-redirect` off `origin/feat/ams-api`) A.2's 7 page redirects. A.1's deletions, A.3/A.4, and A.8/A.9 remain deferred — not done. See the phase-by-phase notes below for exactly what changed and what's still open. Both repos have uncommitted changes as of this note — nothing has been committed or pushed yet.

---

## Workstream B — Contabilidad-on-electronic-payment bridge

### Key finding that changes the original ask's assumption
Traced the AMS electronic-payment path end to end: `ElectronicPaymentController::initiate` → `PropertyTaxDocumentGenerationService` creates an AMS-native `property_tax_invoices` row (no financiero write-back) → `ElectronicPayment::fromPayable($invoice)`. **There is no matching `tesoliquidapredial` row in financiero for an electronically-paid invoice.** So the new endpoint can't "look up financiero's own `idpredial`" — AMS must push a **self-contained breakdown** in the payload.

Also found a better reference implementation than the old dead AMS code: `financiero/tesoreria/predial_abonos/crear/ContabilidadTrait.php::insertContabilidadCaja()` (confirmed present, 30KB, actively used by `teso-abonosPredialCrear.php`) already implements the identical concepto-code switch/case (20-34: predial/ambiental/bomberil/interest/discount/alumbrado) against `conceptoscontables_det`/`tesoingresos_predial(+_det)`, writing `comprobante_cab`/`comprobante_det`/`pptorecibocajappto`/`tesoreciboscaja_det` — current schema, still maintained, safer base than the v0.1 AMS helpers (which depend on models/tables that no longer exist).

### B.1 New financiero-side endpoint
**File:** `financiero/api/electronic-payment-voucher.php` — follows `financiero/api/forgiveness-vouchers.php` exactly:
- `require vendor/autoload.php` + `comun.inc`, JSON content-type header, `ams_require_inbound_token()` guard (from `ams/Helpers.php`, unchanged).
- Manual `json_decode(file_get_contents('php://input'), true)`, per-field validation → `422` with a descriptive `{"error": "..."}` body per failure branch. Every failure path (DB connect, missing account-code config, prepare/execute failure) must return a clear JSON error — never a blank/500 with no body. This is the server-side equivalent of the standing "UI alerts over log files" preference for this codebase: the caller (AMS) needs something to display/log, since financiero's server logs aren't reliably accessible on this deployment.
- **Idempotency guard** (new — not in `forgiveness-vouchers.php`, but necessary for a webhook-driven flow): check for a prior `tesoreciboscaja`/`comprobante_cab` row referencing the same `electronic_payment_id` before inserting; short-circuit `200 {"ok": true, "already_processed": true}` if found.
- `conectar_v7()` → transaction → mint `tesoreciboscaja.id_recibos` via insert + `mysqli_insert_id()` (matching how the live `ContabilidadTrait`/recibo-caja code mints it — not the `MAX+1 FOR UPDATE` pattern, which is specific to `comprobante_cab.numerotipo` in the forgiveness-voucher file).
- Insert `comprobante_cab` (pick an unused `tipo_comp` value — audit distinct existing values first; don't reuse 5 or 90, both already mean something else) + `tesoreciboscaja` header, then run the same concepto switch/case as `ContabilidadTrait::insertContabilidadCaja()` per payload line item, sourcing GL accounts from `conceptoscontables_det` and the codigo/concepto/`cuentapres`/`fuente` catalog from `tesoingresos_predial(+_det)` — except read the alumbrado amount **directly from the payload** instead of `ContabilidadTrait`'s `tesoliquidapredial_desc` lookup (that table won't have a row for an AMS-originated payment).
- Insert paired `comprobante_det` + `pptorecibocajappto` + `tesoreciboscaja_det` rows, `commit()`/`rollback()`, close, final JSON `{"ok": true, "id_recibos": ..., "numerotipo": ...}`.
- **Refactor to avoid a third copy of the 34-branch switch/case**: extract the reusable computation + insert helpers out of `ContabilidadTrait` into a shared file both the existing abono flow and this new endpoint `require` (e.g. `financiero/Modelos/Tesoreria/Predial/ContabilidadPredialShared.php`) rather than forking the logic again.

### B.2 Payload shape (AMS → financiero, self-contained per the key finding above)
```json
{
  "electronic_payment_id": "01ARZ3...",
  "payable_type": "invoice",
  "payable_consecutive": 1234,
  "cadastral_code": "01-02-...",
  "payer_identification": "900123456",
  "payment_provider": "ecollect",
  "amount": 452300.00,
  "assessments": [{
    "fiscal_year": 2025,
    "is_current_year": true,
    "property_tax": {"net_value": 300000, "incentive_discount": 15000},
    "fire_department": {"net_value": 20000, "interest": 500},
    "environmental": {"net_value": 25000, "interest": 700},
    "street_lighting": {"net_value": 18000},
    "property_tax_interest": 4200
  }]
}
```
Maps ~1:1 onto both `ContabilidadTrait`'s expected detail shape and AMS's own `AssessmentDetail` per-type fields (`property_detail`/`fire_department_detail`/`environmental_detail`/`street_lighting_detail`) — AMS-side assembly is a straight field mapping off `Assessment::details`, no new computation.

### B.3 AMS-side changes

**Items 1-3 done 2026-08-17** (item 4 done same day, see below); **B.1/B.2 — the financiero-side endpoint itself — remains unbuilt** (separate `financiero` submodule repo, out of scope for that session). The payload shape actually implemented iterates `AssessmentDetail.type` generically (matching the real model shape) rather than the fixed named keys (`property_tax`/`fire_department`/...) originally sketched in §B.2 above — reconcile the two when B.1 is finally built.

1. New `app/Private/Services/Financiero/Treasury/FinancieroElectronicPaymentVoucher.php`, mirroring `FinancieroForgivenessVoucher.php` (confirmed present at `app/Private/Services/Financiero/Treasury/FinancieroForgivenessVoucher.php`): builds the B.2 payload from an `ElectronicPayment`'s `payable`/assessments, calls `FinancieroApiClient::post('/electronic-payment-voucher', $payload)` wrapped in `try/catch(\Throwable) { Log::error(...) }` — non-blocking, must never fail the citizen's payment confirmation.
2. **Call site**: inside `ElectronicPayment::updateStatus()` (`app/Private/Models/Treasury/ElectronicPayment.php`), next to the existing `markPaid()` call, guarded to fire once on the transition into `SUCCEEDED`. Not a listener on `ElectronicPaymentStatusUpdated` — that event is broadcast-only (citizen-facing payment-result channel), currently has zero listeners, and mixing a business-critical accounting write into a broadcast event's delivery path is the wrong shape.
3. Guard the call to only fire for property-tax `payable_type`s (`Invoice`/`AuthorizedInvoice`/`Agreement`) so a future non-property-tax electronic payment doesn't silently trigger a predial-shaped payload.
4. **Delete** `app/Private/Helpers/Treasury/PredialTransactionContabilidad.php` (confirmed dead: `grep -rln "PredialTransactionContabilidad" app` matches only itself; its dependency `PredialTransaction` model doesn't exist in the current codebase). Independent cleanup commit, not entangled with B.1-B.3. **Done 2026-08-17.**
5. **Do not port** `ContabilidadPrescripcion.php` or `NuveiWebhookController.php` from AMS's v0.1 `main` branch — Nuvei is fully retired (zero references on `develop/v0.2`), and prescripción (statute-of-limitations write-off) accounting should be scoped separately against current models if/when actually needed. The goal is to preserve the *pattern* (financiero-side endpoint for post-payment bookkeeping), not resurrect this specific old integration.
   - **Revised (2026-10-13): `OldLiquidacion` is replaced by a transitional bridge mirror.** The original call was wrong for the cash desk: `teso-recibocaja.php`, the recibo-de-caja reflejar pages and `ReconocimientoLiquidacionModel` still read `tesoliquidapredial*` by `idpredial` (= invoice `consecutive`), and nothing in v0.2 wrote them, so AMS-created invoices were not found at the counter. AMS now mirrors `Invoice` rows through `api/property-tax-liquidations.php` / `api/property-tax-liquidation-state.php` (`FinancieroPropertyTaxLiquidation` + `SyncPropertyTaxLiquidation`). It is explicitly temporary — see `gaps.md` §6, "Retire the `tesoliquidapredial*` mirror".

### B.4 Verification
No PHPUnit/Pest exists in financiero — verify the new endpoint with `php -l` plus a manual `curl` smoke test (hand-built JSON payload + `AMS_INBOUND_TOKEN` bearer header) against a local/staging instance. On the AMS side: standard `php artisan test` coverage for `FinancieroElectronicPaymentVoucher` (mock `FinancieroApiClient`) and an integration test asserting `ElectronicPayment::updateStatus()` calls it exactly once on the SUCCEEDED transition, not on repeats.

---

## Workstream A — Full property-tax migration + cleanup (119 files)

### Phase A.1 — Independent cleanup (no dependencies, do any time)
- **Delete 19 confirmed-dead files** (verified against the live menu source of truth, `financiero/Librerias/services/Navegacion/Utiles/Variables.php` — no `opciones` DB dump exists to check against, so this was confirmed via link/include tracing instead): `teso-predial01.php`, `teso-predial2.php`, `teso-predial_ACTUAL.php`, `teso-predial-ANT.php`, `teso-predial_autoriza.php`, `teso-predial-manual.php`, `teso-predial_manual.php`, `teso-autorizapredial01.php`, `teso-abonoacuerdopredial.php`, `teso-editaabono.php`, `teso-acuerdopredial.php`, `teso-acuerdopredialver.php`, `teso-buscaacuerdopredial.php`, `pdfacuerdo.php`, `acuerdopdf.php`, `teso-ams-pdf_factura_masivas.php` (unrelated near-namesake of the already-removed `ams-pdf-factura_masivas.php`), `teso-estadocuenta01.php`, `teso-estadocuentamasivo.php` (no hyphen), `teso-reporteestadoscuenta.php`.
- **Repoint stale hub links, then retire** (don't delete outright — these are live via old links even though newer AMS-backed pages already exist in the menu): `teso-gestionpredial.php`'s link to `teso-autorizapredial*` → repoint to `teso-predial-autorizado.php`; `teso-informespredios.php`'s links to `teso-estadocuenta*` → repoint to `teso-ams-estadocuentas.php`. Once repointed and confirmed unreferenced, delete the old trio/duo.
- `teso-predial.php`/`teso-predialver.php` are also live via the main menu but are NOT simple duplicates (they're the actual Gen-1 workflow) — these get migrated in A.3, not just link-repointed.
- **New cleanup candidates found 2026-08-17** (not in the original A.1 list, same zero-consumer pattern as A.6's unidades prediales — see there): "clasificacion" domain files (`teso-clasificacion.php`, `teso-clasificacionpredial.php`, `teso-editaclasificacion.php`, `teso-editaclasificacionpredial.php`, `teso-buscaclasificacion.php`, `teso-buscaclasificacionpredial.php`, all under `financiero/tesoreria/predial/`, + `.js` counterparts) and the `clasificacion`/`clasificacion_predios` tables — confirmed zero references anywhere in `financiero/` outside these files, folded into cleanup rather than built. **Do not confuse with** `financiero/activos_fijos/clasificacion/` or the top-level `acti-*clasificacion*.php`/`presu-*clasificacion*.php`/`cambio-clasificacion-activos.php` — unrelated fixed-assets/budget classification, same name, different domain. None of A.1's items (original or these two additions) were executed 2026-08-17 — this remains `financiero`-submodule work in a separate repo.

### Phase A.2 — Finish partially-migrated families
**Superseded in mechanism, and redirects done 2026-08-17.** Native AMS Inertia UI now exists for all three families (`properties.agreements`, `properties.agreements.payments`, `properties.authorized_invoices`, plus top-level cross-property `agreements`/`authorized_invoices` index routes — see `docs/gaps.md` §7). "Finishing" these families meant **redirecting** financiero's create/search/edit pages to the native AMS pages, not making the old raw-SQL pages call bridge endpoints directly.

**Important correction to this doc's original file paths**: the navigable frontend page for a `tesoreria/{feature}/{action}/teso-X.php` module is **not** that nested file — it's `financiero/teso-X.php` at the submodule root (same basename), which renders the full page shell and loads the nested file's `.js` companion as a Vue module. The nested `.php` file is an AJAX backend/class file with no HTML output. All redirects below were made to the root-level files.

Done, each its own commit on `feat/native-agreements-redirect` (branched from `origin/feat/ams-api`), replaced with the one-line `AMS\Embed::create($path, 'teso', ':: IDEAL 10 - Tesorería')` pattern (matching `teso-ams-estatutos.php`'s existing precedent):
- `teso-acuerdosPredialCrear.php`, `teso-acuerdosPredialBuscar.php`, `teso-acuerdosPredialEditar.php` → `private/treasury/agreements` (top-level index; this also fixes the confirmed live defect below, since financiero no longer runs its own raw-SQL `insertData()` at all).
- `teso-abonosPredialCrear.php`, `teso-abonosPredialBuscar.php`, `teso-abonosPredialEditar.php` → also `private/treasury/agreements` (abonos are managed from within an agreement's native Show page, not a separate top-level list).
- `teso-predial-autorizado.php` (the actual current entry point for `tesoreria/predial_otros/` — not `teso-autorizapredial*.php`, which are the older pre-migration predecessors already on the A.1 deletion list) → `private/treasury/authorized_invoices`.

**Deleted 2026-08-17**: the now-orphaned nested files — `tesoreria/predial_acuerdos/{crear,buscar,editar}/*.php+.js` (6 files), `tesoreria/predial_abonos/{crear,buscar,editar}/*.php+.js` + `ContabilidadTrait.php`/`LiquidacionTrait.php`/`ReciboTrait.php` (9 files), `tesoreria/predial_otros/**` (`PredialAutorizadoController.php`, `PredialAutorizadoModel.php`, `functions_predial_autorizado.js`, 3 files) — 18 files total, confirmed dead via a fresh reference sweep (zero remaining `.php`/`.js` references anywhere in `financiero/` after the A.2 redirects landed; the one `LiquidacionTrait` name match found is an unrelated, differently-located HR/payroll trait, not a reference to this one). `git rm -r`'d, same branch/commit as the redirects, not yet committed.

**Historical context, resolved**: `teso-acuerdosPredialCrear.php`'s old `insertData()` had a confirmed defect — it never called the bridge's `createAgreement()`, only raw `INSERT INTO tesoacuerdopredial(...)` — moot now that the page is a straight redirect.
- Fixed `PredialAutorizadoController::getData()`'s known FIXME — **done 2026-08-17**: `AccountStatementController::show()` (`app/Private/Http/Controllers/Api/Financiero/PropertyTax/AccountStatementController.php`) now eager-loads `assessments.details`, matching `index()`.

**Update 2026-10-21 (agreement parity work).** Agreement payments are now booked in Financiero by AMS itself (`api/agreement-payment-voucher*.php`, see `financiero-bridge.md`), which was the blocker for merging the redirect branch. The financiero PR carries the redirects, the 18-file cleanup, the removal of the Gen-1 agreement pages (`teso-acuerdopredial*.php`, `teso-buscaacuerdopredial.php`, `teso-abonoacuerdopredial.php`, `teso-editaabono.php`, `teso-buscaabonos.php`, `pdfacuerdo.php`, `acuerdopdf.php` and their PDF/Excel companions) and a redirect of `teso-reporteacuerdosdepago.php` to the native list. `teso-abonosPredialPdf.php`/`Excel.php` are unreferenced but kept: AMS has no abono receipt document yet.

### Phase A.3 — Main predial workflow (`teso-predial.php` + `teso-predialver.php`)
- Highest-traffic live pages; full Gen-1 rewrite onto the bridge. Biggest single pair in the migration, root of most other predial workflows.
- **Converge the ambiental-rate computation here**: `teso-causacionpredial.php` and `teso-reconocimientoPredial.php` currently compute the same environmental-surcharge figure two different ways (one local, one via AMS's `getEnvironmentalRateSetting()`) — both should read the AMS method as the single source of truth once this phase lands.

### Phase A.4 — Cash-receipt family (20 files) + cross-module HR coupling
- `teso-recibocaja.php`/`teso-anularecibocaja.php`/`teso-buscapredial.php` already done; extend to the remaining 17.
- Handle `hum-buscacesantias.php` and `hum-buscaliquidacion.php` (HR pages that currently flip `tesoliquidapredial.estado` directly, a copy-pasted "void a cash receipt" block reaching across module boundaries): once `tesoliquidapredial` is gone, check whether `reverseInvoicePayment`/`reversePaymentReceipt` (already in `ams/PropertyTax.php`) already cover their use case before assuming a new bridge method is needed.

### Phase A.5 — Reporting (12 files) — scope decision needed first
- 2 exógena reports already done; extend the pattern to the remaining 10.
- **Before touching "conceptos contables predial" (5 files) or `tesoingresos_predial(+_det,_precios,_presupuesto)`**: get an explicit call on scope. These map concepto codes to GL accounts/budget sources for predial income lines — chart-of-accounts wiring, not property-tax domain data, and both the abono flow and Workstream B's new endpoint depend on it staying in financiero regardless of migration progress elsewhere. **Recommendation: carve this group out of the "migrate to AMS" count entirely** — treat it like `conceptoscontables_det`/`tesoparametros` (general treasury config, intentionally not migrated).

### Phase A.6 — `tesoreria/predial/` unidades prediales (3 files) + bank-correction tools (2 files)
**Superseded 2026-08-17.** Original text: "New `ams/PropertyTax.php` surface likely needed: unidades-prediales CRUD (horizontal-property sub-unit lookup/edit — nothing currently covers this)." This assumption was wrong on inspection: "unidades prediales" is not property sub-unit records at all — it's a small settings catalog (`teso_tipos_unidad`: unit-type label + active flag) crossed with a per-fiscal-year value table (`teso_unidades_predial`), edited via `teso-tiposunidadpredial.php`/`teso-unidadpredial.php`/`teso-editaunidadpredial.php`/`teso-buscaunidadpredial.php`. A repo-wide search of `financiero/` found **zero files outside these four that read either table** — no tax/liquidación calculation consumes the values. Decision: fold into A.1 cleanup instead of building a native feature (do not confuse `FiscalUnit`/`FiscalUnitValue` — an unrelated, already-built AMS concept, despite the similar name). Bank-correction tools (2 files): unaffected by this change, still need their own audit at execution time.

### Phase A.7 — Rate-table / property-master groups (`tesoprediosavaluos`, `tesopredios`, `tesodescuentoincentivo`, `tesotasainteres`, `estratos`, `rangoavaluos`, `teso_clasificapredios`)
- These are table-touch counts, not distinct files — heavy overlap, so batch by workflow when scheduling actual work, not by table.
- New `ams/PropertyTax.php` surface needed: rate-table lookups as pure config reads, and a bulk invoice-generation trigger if `PropertyTaxDocumentGenerationService`'s bulk path isn't already reachable from financiero (`bulkAssessments` exists for reads only).
- **Confirmed 2026-08-17: the AMS side of this is already substantially covered**, not a feature gap — `estratos` → `PropertyRecord.stratum`, `tesotasainteres` → `InterestRate`, `tesodescuentoincentivo` → `IncentiveDiscount`, `rangoavaluos` → `FiscalUnitRange`, `tesoprediosavaluos`/`tesopredios` → already superseded by `Property`/`PropertyRecord`/`Assessment`. This phase is really "point financiero's remaining raw reads at data AMS already has," smaller than originally assumed.

### Phase A.8 — "Reflejar" family (14 files) — last, by design
- Widest blast radius: reads predial's local state to post into contabilidad/presupuesto/CCPET (three other modules). Doing this last means the upstream data shape is stable first.
- New `ams/PropertyTax.php` surface: consider a pull-style `getPaymentAccountingBreakdown($consecutive)` reusing (a superset of) Workstream B's payload shape, rather than designing a fourth data shape for this.

### Phase A.9 — Gen-2 interim mirror cleanup
- Once the 7 files on `predios`/`predio_propietarios`/`predio_avaluos`/`predio_informacions` are migrated (covered across A.2-A.4; `teso-ams-pdf_factura_masivas.php` is already dead per A.1), grep-sweep for zero remaining references and drop those 4 tables plus the already-orphaned `predio_tipos`/`destino_economicos`/`codigo_destino_economicos`, as their own small PR.

### Verification approach (applies to all of Workstream A)
No test framework exists in financiero (confirmed — no PHPUnit/Pest, only `illuminate/database`/Guzzle/PhpSpreadsheet/dotenv/JasperPHP/Carbon in `composer.json`). Verify each migrated file with `php -l` plus a manual click-through against a staging tenant before merging each phase.

---

## Sequencing between B and A

Land **B first, independently** — it's a pure gap today (nothing electronic-payment-related reaches financiero currently) and does not depend on Gen-1 tables surviving Workstream A, since the electronic-payment flow never touched them to begin with. The only cross-dependency is the Phase A.5 scope decision (conceptos-contables-predial / `tesoingresos_predial`), since B's endpoint reads those same tables regardless of how far A goes — resolve that decision before finalizing B.1.
