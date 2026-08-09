# Plan: AMS as sole property-tax authority + financiero-side contabilidad endpoint

## Context

`financiero` (legacy PHP treasury app) and `ams` (Laravel v13, sibling app) are mid-migration: property-tax data is meant to live only in AMS's `Property`/`Assessment`/`AssessmentDetail`/`AccountStatement`/`Agreement`/`AuthorizedInvoice` models, reached through `financiero/ams/PropertyTax.php`. A prior audit found **131 financiero files touch predial tables, but only 12 (9%) are on the AMS bridge** — the rest still run raw SQL against three coexisting generations of local storage (legacy `teso*predial*` tables, an interim `predios`/`predio_*` mirror, and the current AMS API). This plan finishes that migration, deletes the dead/duplicate files found along the way, and — separately — restores a capability that was dropped when AMS's payment models were rewritten: writing accounting entries into financiero after an electronic property-tax payment is approved. That used to happen via AMS reaching directly into financiero's MySQL database (`tenant()->financieroDB()`); this plan rebuilds it as a financiero-side HTTP endpoint that AMS calls, matching the bridge pattern already used elsewhere (`forgiveness-vouchers.php`).

Two independent workstreams: **(B) the contabilidad bridge** (pure gap today, no dependency on A) and **(A) the full predial migration + cleanup** (119 files, phased). Do B first since it's small and self-contained; A is the long-running effort.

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
1. New `app/Private/Services/Financiero/Treasury/FinancieroElectronicPaymentVoucher.php`, mirroring `FinancieroForgivenessVoucher.php` (confirmed present at `app/Private/Services/Financiero/Treasury/FinancieroForgivenessVoucher.php`): builds the B.2 payload from an `ElectronicPayment`'s `payable`/assessments, calls `FinancieroApiClient::post('/electronic-payment-voucher', $payload)` wrapped in `try/catch(\Throwable) { Log::error(...) }` — non-blocking, must never fail the citizen's payment confirmation.
2. **Call site**: inside `ElectronicPayment::updateStatus()` (`app/Private/Models/Treasury/ElectronicPayment.php`), next to the existing `markPaid()` call, guarded to fire once on the transition into `SUCCEEDED`. Not a listener on `ElectronicPaymentStatusUpdated` — that event is broadcast-only (citizen-facing payment-result channel), currently has zero listeners, and mixing a business-critical accounting write into a broadcast event's delivery path is the wrong shape.
3. Guard the call to only fire for property-tax `payable_type`s (`Invoice`/`AuthorizedInvoice`/`Agreement`) so a future non-property-tax electronic payment doesn't silently trigger a predial-shaped payload.
4. **Delete** `app/Private/Helpers/Treasury/PredialTransactionContabilidad.php` (confirmed dead: `grep -rln "PredialTransactionContabilidad" app` matches only itself; its dependency `PredialTransaction` model doesn't exist in the current codebase). Independent cleanup commit, not entangled with B.1-B.3.
5. **Do not port** `ContabilidadPrescripcion.php`, `OldLiquidacion.php`, or `NuveiWebhookController.php` from AMS's v0.1 `main` branch — Nuvei is fully retired (zero references on `develop/v0.2`), `OldLiquidacion` writes a raw `tesoliquidapredial*` shape AMS itself no longer produces, and prescripción (statute-of-limitations write-off) accounting should be scoped separately against current models if/when actually needed. The goal is to preserve the *pattern* (financiero-side endpoint for post-payment bookkeeping), not resurrect this specific old integration.

### B.4 Verification
No PHPUnit/Pest exists in financiero — verify the new endpoint with `php -l` plus a manual `curl` smoke test (hand-built JSON payload + `AMS_INBOUND_TOKEN` bearer header) against a local/staging instance. On the AMS side: standard `php artisan test` coverage for `FinancieroElectronicPaymentVoucher` (mock `FinancieroApiClient`) and an integration test asserting `ElectronicPayment::updateStatus()` calls it exactly once on the SUCCEEDED transition, not on repeats.

---

## Workstream A — Full property-tax migration + cleanup (119 files)

### Phase A.1 — Independent cleanup (no dependencies, do any time)
- **Delete 19 confirmed-dead files** (verified against the live menu source of truth, `financiero/Librerias/services/Navegacion/Utiles/Variables.php` — no `opciones` DB dump exists to check against, so this was confirmed via link/include tracing instead): `teso-predial01.php`, `teso-predial2.php`, `teso-predial_ACTUAL.php`, `teso-predial-ANT.php`, `teso-predial_autoriza.php`, `teso-predial-manual.php`, `teso-predial_manual.php`, `teso-autorizapredial01.php`, `teso-abonoacuerdopredial.php`, `teso-editaabono.php`, `teso-acuerdopredial.php`, `teso-acuerdopredialver.php`, `teso-buscaacuerdopredial.php`, `pdfacuerdo.php`, `acuerdopdf.php`, `teso-ams-pdf_factura_masivas.php` (unrelated near-namesake of the already-removed `ams-pdf-factura_masivas.php`), `teso-estadocuenta01.php`, `teso-estadocuentamasivo.php` (no hyphen), `teso-reporteestadoscuenta.php`.
- **Repoint stale hub links, then retire** (don't delete outright — these are live via old links even though newer AMS-backed pages already exist in the menu): `teso-gestionpredial.php`'s link to `teso-autorizapredial*` → repoint to `teso-predial-autorizado.php`; `teso-informespredios.php`'s links to `teso-estadocuenta*` → repoint to `teso-ams-estadocuentas.php`. Once repointed and confirmed unreferenced, delete the old trio/duo.
- `teso-predial.php`/`teso-predialver.php` are also live via the main menu but are NOT simple duplicates (they're the actual Gen-1 workflow) — these get migrated in A.3, not just link-repointed.

### Phase A.2 — Finish partially-migrated families
- `tesoreria/predial_acuerdos/buscar/teso-acuerdosPredialBuscar.php` (crear/editar siblings already done).
- `tesoreria/predial_abonos/buscar/teso-abonosPredialBuscar.php`, `.../editar/teso-abonosPredialEditar.php`, and `.../crear/teso-abonosPredialCrear.php` (currently partial — uses `LiquidacionTrait` but still touches Gen-2 `predios`/`predio_*` tables directly too).
- **Do first in this phase**: fix `PredialAutorizadoController::getData()`'s known FIXME (blocked on AMS's `AccountStatementController::show()` not eager-loading `assessments.details`, already flagged in both repos) — unblocks the authorized-invoice flow before the abonos/acuerdos work needs the same assessment-detail data.
- No new `ams/PropertyTax.php` methods needed here — `getAgreement`/`createAgreement`/`recordAgreementPayment` already cover it.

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
- New `ams/PropertyTax.php` surface likely needed: unidades-prediales CRUD (horizontal-property sub-unit lookup/edit — nothing currently covers this). Bank-correction tools: audit at start of phase, may need no new bridge surface.

### Phase A.7 — Rate-table / property-master groups (`tesoprediosavaluos`, `tesopredios`, `tesodescuentoincentivo`, `tesotasainteres`, `estratos`, `rangoavaluos`, `teso_clasificapredios`)
- These are table-touch counts, not distinct files — heavy overlap, so batch by workflow when scheduling actual work, not by table.
- New `ams/PropertyTax.php` surface needed: rate-table lookups as pure config reads, and a bulk invoice-generation trigger if `PropertyTaxDocumentGenerationService`'s bulk path isn't already reachable from financiero (`bulkAssessments` exists for reads only).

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
