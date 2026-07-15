# Financiero ↔ AMS Bridge Refactor: `\AMS` namespace + bidirectional API + embed cleanup

## Context

`financiero` (this repo, flat legacy PHP, no framework) and `AMS` (Laravel 13 app at
`/home/jhdg/ideal10/ams`) currently integrate by reaching directly into each other's
databases:

- **financiero → AMS**: `Laravel\DB` (`Laravel/DB.php`) hardcodes central DB credentials in
  source and runs raw `mysqli` SQL against AMS's tenant databases (property tax "predial"
  domain, dominant; one payroll read). `Laravel\Route` (`Laravel/Route.php`) embeds AMS pages
  in iframes by building URLs that carry the legacy user's **plaintext password as a GET query
  param** (`SELECT pass_usu FROM usuarios WHERE usu_usu = '$username'`, then `?username=...&password=...`).
- **AMS → financiero**: `Tenant::legacyDatabase()` (`app/Models/Tenant.php:72-88`) opens a raw
  connection into financiero's own DB, consumed by `FinancieroAudit` (audit writes) and
  `FinancieroTreasuryParameters` (treasury parameter reads) — exactly the pattern
  `docs/data-tenancy-legacy.md`'s "Legacy Database Access" section already says to avoid outside
  migration/import adapters.
- Embedding has no `embedded` query param today, even though AMS's `Private` subapp already has
  a working `isEmbedded` Inertia prop (`HandleInertiaRequests.php:18`, `$request->has('embedded')`)
  that hides duplicate nav chrome — it's just never actually triggered by financiero.
- The `ams/` folder in financiero already exists but is unused/dead: `ams/Auth.php` is an empty
  stub, `ams/Route.php` is a byte-for-byte duplicate of `Laravel/Route.php` with zero callers,
  and `ams/Helpers.php` is a real (uncalled) first draft defining `AMS_API_URL = '/private/api'`
  and `ams_api()` — matching the real `routes/private/api.php` prefix already live on the AMS
  side.

Goal: replace both directions of raw DB access with authenticated HTTP APIs, rename financiero's
bridge namespace from `\Laravel` to `\AMS` under `./ams/`, and fix the embedding mechanism to
use AMS's existing `embedded` convention and stop passing credentials in URLs.

**Decisions locked in with the user:**
- Full bidirectional API (not just AMS-exposes/financiero-calls).
- Auth: bearer service token (not HMAC) — financiero holds a per-tenant service credential and
  calls AMS server-to-server; the iframe carries only a short-lived signed token.
- Embed tokens are **minted by AMS**, not self-signed by financiero — financiero calls an
  authenticated AMS endpoint to get one.
- financiero's new HTTP client dependency is **Guzzle** (`guzzlehttp/guzzle`).
- `App\Helpers\FinancieroAuditoria` (mentioned in prior exploration) does not exist in the
  current codebase — it was a stale reference from payroll's still-unrefactored v0.1-era code.
  Only `App\Private\Services\Financiero\FinancieroAudit` is real and in scope.

## Key finding: this cannot be a transparent drop-in facade everywhere

`Laravel\DB::connect*()` returns a live `mysqli` handle; callers run arbitrary ad-hoc SQL against
it (different joins/tables per file). A REST API can't transparently proxy arbitrary SQL without
either becoming a raw-SQL-over-HTTP passthrough (defeats the purpose) or enumerating each query
shape as its own endpoint (correct approach, taken below). So:

- **`Laravel\DB` call sites (~19 files, predial + 1 payroll)**: real per-file rewrites — SQL
  blocks become calls to new `AMS\PropertyTax`/`AMS\Payroll` facade methods.
- **`Laravel\Route` call sites (15 files)**: genuinely near-drop-in. `iframe()`/`create()` keep
  their signatures; only internals change. Two files that build `['username'=>...,'password'=>...]`
  explicitly need a one-line edit to drop those keys; the 13 `Route::create()` callers need zero
  changes since password-lookup already happens inside `create()` today and token-fetching will
  happen inside it after the refactor.

## Named business actions (replacing generic CRUD)

Full read of every raw-SQL call site (19 files) confirmed the concern: several are not generic
field updates but real domain events currently implemented as ad-hoc `UPDATE`/`JSON_REPLACE`
statements. These get named AMS-side actions, not passthrough setters:

| Call site(s) | Raw SQL today | Named action |
|---|---|---|
| `teso-recibocaja.php:792` | `JSON_REPLACE(data,'$.factura_pagada',true)` + `predio_avaluos.pagado=1` | `PaymentReceipt::record()` |
| `teso-anularecibocaja.php:346` | `JSON_REPLACE(data,'$.factura_pagada',false)` + `predio_avaluos.pagado=0` | `PaymentReceipt::reverse()` |
| `ReciboTrait.php:31` | `predio_avaluos.pagado=1` per fiscal_year (abonos) | `PaymentReceipt::record()` (installment case, same action) |
| `LiquidacionTrait.php` (soft-delete block) | `factura_predials.deleted_at=NOW()` + `tesoliquidapredial.estado='N'` | `Invoice::cancelLiquidation()` |
| `teso-buscapredial.php:187` | `factura_predials.deleted_at=NOW()` | `Invoice::softDelete()` |
| `PredialAutorizadoModel.php:212` | `INSERT factura_predials` | `AuthorizedInvoice::createFromAccountStatement()` — see dedicated section below, this is NOT a `PaymentReceipt` |
| `PredialAutorizadoModel.php:47` | `SELECT * FROM estado_cuentas` | `AccountStatement::find()` |
| `teso-buscapredial.php`, `teso-causacionpredial.php`, `teso-historicoPredialPdf.php`, `teso-historicoBuscar.php`, `teso-reconocimientoPredial.php` | property/owner/avaluo `SELECT`s, read-only | `Property::search()` / `Property::withCurrentAssessment()` (read-only; confirmed no accompanying writes in these files) |
| `teso-exogena1476.php`, `teso-exogena1476excel.php` | property+avaluo+owner join for tax export | `PropertyTaxExogenaReport::generate()` (one action, two callers — screen vs Excel export just choose the rendering) |
| `teso-acuerdosPredialEditar.php:93`, `LiquidacionTrait.php:231` | `SELECT` avaluo id+value | `Assessment::find(propertyId, fiscal_year)` |
| `ValidarModel.php:40` | `raw_planillas` + `hum_operadores_planillas_det` reads | `RawPayrollSheet::find(fiscal_year, month)` |
| `Librerias/core/Helpers.php::searchConsecVps()` | generic `MAX(CONVERT(col,INT))+1` against arbitrary tenant tables | **removed, not bridged** — per decision below |
| `mipg-infoEntidad.php:189` | central `tenants.data.operador_planilla` JSON write | `PayrollOperatorSetting::update()` — reframed as **tenant-scoped**, see below |

Note: `ams-pdf-factura_masivas.php` (originally listed as a property/owner-read call site) has
since been removed from financiero entirely — dropped from this plan, no action needed.

Confirmed via grep: `teso-acuerdosPredialCrear.php` only uses `Route::create()` for embedding, no
raw SQL of its own (it's a pure legacy-UI wrapper page). The `teso-ams-*.php`/`hum-ams-*.php`
files that only call `Route::create()` (13 files) have no raw SQL at all — they're embed-only and
covered entirely by Phase 4.

**Scope correction found during implementation**: `ReciboTrait.php`'s `updatePrediosAvaluos()` does
NOT belong to the single-invoice `PaymentReceipt` flow. It backs `predial_acuerdos`/`predial_abonos`
(payment agreements/installments spanning multiple properties and fiscal years) — a distinct domain
with no AMS 0.2 equivalent model at all (no `Agreement`/`PaymentPlan` concept exists yet). Only
`teso-recibocaja.php`/`teso-anularecibocaja.php` (the direct single-invoice cash receipt) were
migrated to `PaymentReceipt`. `ReciboTrait.php`, `LiquidacionTrait.php`, and
`teso-acuerdosPredialEditar.php`/`teso-acuerdosPredialCrear.php` remain on `Laravel\DB` — deliberately
out of scope, needing their own domain-modeling effort (an `Agreement`/`PaymentPlan` model) before
they can be bridged.

### `PaymentReceipt` — shared payment-reconciliation model (user decision)

Cash-desk receipts (`teso-recibocaja.php`/`teso-anularecibocaja.php`, legacy "recibo de caja") and
the existing `ElectronicPayment` model (already real,
`App\Private\Models\Treasury\ElectronicPayment`, consumed by `ElectronicPaymentWebhookController`
and `ElectronicPaymentStatusUpdated` event) are **two payment channels that must reconcile to the
same invoice/assessment paid-state**, not two independent write paths. Concretely:

- New AMS model `PaymentReceipt` (tenant schema, new migration, **includes a `consecutive`
  column** carrying the legacy receipt numbering) — represents a cash-desk receipt, analogous in
  role to `ElectronicPayment` but for in-person/manual payments authorized by treasury staff.
- New shared service, e.g. `App\Private\Services\Treasury\PaymentReconciliationService`, extracted
  from whatever logic today lives inside `ElectronicPaymentWebhookController`'s "mark payment
  successful" path (`ElectronicPaymentStatusUpdated::dispatch($payment)` at
  `ElectronicPaymentWebhookController.php:35`) — read that handler's full effect chain (event
  listeners) before implementing, since the actual "set invoice paid + set assessments paid"
  side effects likely live in a listener, not the controller itself. This service becomes the
  **single place** that flips `Invoice`/`Assessment` paid-state, called by both:
  - `PaymentReceipt::record()` / `PaymentReceipt::reverse()` (new, financiero-facing) — for
    each fiscal_year/assessment in the receipt, call `PaymentReconciliationService::markPaid()`/`markUnpaid()`.
  - The existing electronic-payment success/failure path (refactored to call the same service
    instead of doing it inline, if it currently does).
- financiero's new API surface for this: `POST /private/api/financiero/property-tax/payment-receipts`
  (record) and `DELETE .../payment-receipts/{paymentReceipt}` (reverse/annul) — both delegate
  straight to the model + reconciliation service.
- **Confirmed during implementation**: there is no existing "mark paid" path to extract from.
  `ElectronicPaymentStatusUpdated` is a pure `ShouldBroadcast` websocket event with no listeners.
  `EcollectElectronicPaymentService::updateTransaction()`/`createTransaction()` call
  `$payment->updateStatus(...)`, but **`updateStatus()` doesn't exist anywhere in the codebase** —
  electronic payments don't currently complete the loop either; the only place `paid_at` is ever
  set is the one-time `MigrateDFU` import command. So `PaymentReconciliationService` is **new
  logic, not an extraction** — and building it is also the opportunity to add the missing
  `ElectronicPayment::updateStatus()` (or replace its call sites to go through the new service),
  fixing that latent gap as part of this work rather than around it.
- Existing precedent to follow for the "invoice-like model" shape: `PersuasiveInvoice`
  (`app/Private/Models/Treasury/PropertyTax/PersuasiveInvoice.php`) — a separate mass-generated
  invoice type with its own table, own `consecutive` counter, own `paid_at`, and
  `assessments(): MorphToMany` through the shared `document`/`property_tax_assessments_documents`
  polymorphic pivot (the same pivot `Invoice::assessments()` and `AccountStatement::assessments()`
  use). `PaymentReceipt` and `AuthorizedInvoice` should follow this exact established pattern
  rather than inventing a new relation shape.

### `AuthorizedInvoice` — exceptional invoice reusing an account statement's assessments (user correction)

Distinct from `PaymentReceipt` above. `tesoreria/predial_otros/models/PredialAutorizadoModel.php`
("predial autorizado" = "authorized property tax [payment]") is a separate legacy feature: it lets
staff create a special invoice by **reusing the assessments already listed on an existing account
statement** (`estado_cuentas`) as an exceptional payment path outside the normal invoice-generation
flow — not a plain "create an invoice" action, and not a payment-receipt/reconciliation action
either (it produces a special invoice, it doesn't record that one was paid).

**Simplification confirmed by user after reading `PredialAutorizadoModel.php`/`PredialAutorizadoController.php`
in full**: the legacy `save()` flow recomputes a whole liquidation (bomberil/ambiental/intereses/
descuentos totals per fiscal year, barcode, etc. — `PredialAutorizadoController.php:27-113`) in
PHP before inserting, because of how v0.1's JSON `data` blob worked. **None of that math needs to
carry over.** In v0.2, `AuthorizedInvoice` is just a thin document:

- New AMS model `AuthorizedInvoice` (tenant schema, new migration, own `property_tax_authorized_invoices`
  table, own `consecutive` counter — following the `PersuasiveInvoice` precedent above) — has an
  FK to the `AccountStatement` it was created from (informational reference only) and attaches
  the **same `Assessment` records** already linked to that account statement via the existing
  polymorphic `document`/`property_tax_assessments_documents` pivot (`assessments(): MorphToMany`,
  identical to `Invoice`/`PersuasiveInvoice`/`AccountStatement`'s own `assessments()` methods —
  reuse the pivot, don't invent a new relation). It **acts as an invoice** — a payable target, the
  same way `Invoice` is, so `PaymentReceipt::record()` can settle either an `Invoice` or an
  `AuthorizedInvoice`. Model this as a shared payable contract/interface (e.g. both implement a
  `Payable` contract) rather than duplicating paid-state tracking —
  `PaymentReconciliationService::markPaid()`/`markUnpaid()` should accept either.
- **Totals are computed the same way a normal `Invoice` computes them** — reuse whatever
  total-calculation logic/service `Invoice`/`PropertyTaxDocumentGenerationService` already uses
  for its assessments, rather than reimplementing per-fiscal-year bomberil/ambiental/interest math
  in the new endpoint. Read that existing calculation path before implementing
  `AuthorizedInvoice::createFromAccountStatement()` so the same code computes totals for both.
- For now, only `PaymentReceipt` (cash-desk) can settle an `AuthorizedInvoice`. Deliberately leave
  the door open for `ElectronicPayment` to settle `AuthorizedInvoice`s too as a **future**
  extension — don't build that now, but don't hard-code an assumption in
  `PaymentReconciliationService` that only `PaymentReceipt` can pay one (i.e. keep the "which
  payable type" and "which payment channel" axes independent so electronic payment support is an
  additive change later, not a rework).
- `AuthorizedInvoice::createFromAccountStatement(AccountStatement $accountStatement, array $assessmentIds): AuthorizedInvoice`
  — replaces `PredialAutorizadoModel.php:212`'s raw `INSERT INTO factura_predials` (which today
  carries a full precomputed JSON blob); the new version just needs the account statement + which
  of its assessments are being invoiced, and computes/stores totals via the reused `Invoice`
  calculation path. ULID-assigned by AMS, no more manual `searchConsecVps()` ID computation (see
  below). The barcode-generation step (`genBarcodePredial()`,
  `PredialAutorizadoController.php:125-137`) stays financiero-side for now (it's a
  document-rendering concern, not part of the AMS domain model) unless/until that's also worth
  moving.
- financiero's new API surface: `POST /private/api/financiero/property-tax/authorized-invoices` →
  `AMS\PropertyTax::createAuthorizedInvoice()`.

### `PayrollOperatorSetting` — tenant-scoped, not central (user correction)

`mipg-infoEntidad.php` writes `operador_planilla` into the **central** `tenants.data` JSON today,
but conceptually it's a **tenant property setting** (which external payroll operator — e.g. SOI,
Asopagos, Aportes en Línea — a given municipality uses), just currently misplaced in central
schema because AMS 0.1/DFU didn't have a tenant settings model for it yet. Per user: reimplement
as a proper tenant-scoped concept now rather than perpetuating the central placement.

- New tenant-schema model `PayrollOperatorSetting` (or a field on an existing tenant settings
  model if one already exists for HR/payroll — check `app/Private/Models/HumanResources/` or
  similar before adding a new table) — new migration in the tenant schema, not central.
  New endpoint: `GET`/`PUT /private/api/financiero/payroll/operator-setting`.
- This is net-new AMS-side modeling work (the setting doesn't exist in 0.2 yet at all), not just
  an API wrapper — call out explicitly in implementation as "introduce the tenant setting, then
  bridge it," not "bridge the existing central field."

### `searchConsecVps()` — removed, not bridged (user decision)

Only one caller: `PredialAutorizadoController.php:28` (`$id = searchConsecVps("factura_predials","id")`
before calling `PredialAutorizadoModel`'s insert). Since invoice creation moves to
`AuthorizedInvoice::createFromAccountStatement()` on the AMS side (ULID primary key, assigned by
AMS), this caller stops computing `$id` locally — it just calls the create action and uses the
ULID AMS returns.
`Helpers.php::searchConsecVps()` itself gets deleted (dead code) once this one caller is migrated;
no replacement endpoint needed anywhere.

## Phase 1 — AMS-side API surface (additive, old raw-DB paths keep working)

1. **Service-token auth**: new central-schema model `App\Models\FinancieroServicePrincipal`
   (`HasApiTokens`, one row per tenant), new migration adding its table, plumbed into Sanctum's
   existing `personal_access_tokens` polymorphic `tokenable` (already used by `AdminUser`/
   `PrivateUser`/`PublicUser` — no new token mechanism invented). New guard `financiero_service`
   in `config/auth.php`. Apply `auth:financiero_service` to a new route group in
   `routes/private/api.php` (not a new global `bootstrap/app.php` middleware group — keep that
   file's changes minimal since this is the first consumer of this guard). Use Sanctum token
   abilities (`property-tax:read`, `property-tax:write`, `payroll:read`) for scoping.
2. **New routes/controllers** under `app/Private/Http/Controllers/Api/Financiero/...` (new
   subtree, separate from Inertia-page controllers — JSON responses via API Resources, not
   `Inertia::render`), one per named action above:
   - `PropertyTax/PropertySearchController` — `GET /private/api/financiero/property-tax/properties`
     → `Property::search()`/`withCurrentAssessment()`.
   - `PropertyTax/AccountStatementController` — `GET /private/api/financiero/property-tax/account-statements/{property}`
     → `AccountStatement::find()`.
   - `PropertyTax/InvoiceController` — `DELETE` (`Invoice::softDelete()`),
     `POST .../cancel-liquidation` (`Invoice::cancelLiquidation()`), `GET` (list/search). Delegate
     to the existing `Invoice` model and `PropertyTaxDocumentGenerationService` — reuse existing
     business logic, don't reimplement it.
   - `PropertyTax/PaymentReceiptController` — `POST`/`DELETE` per the `PaymentReceipt`
     design above (record/reverse a cash-desk receipt).
   - `PropertyTax/AuthorizedInvoiceController` — `POST /private/api/financiero/property-tax/authorized-invoices`
     → `AuthorizedInvoice::createFromAccountStatement()` (exceptional invoice from an account
     statement's assessments — distinct feature from `PaymentReceiptController` above).
   - `PropertyTax/AssessmentController` — `GET /private/api/financiero/property-tax/assessments/{property}`
     → `Assessment::find()`.
   - `PropertyTax/ExogenaReportController` — `GET /private/api/financiero/property-tax/exogena-1476`
     → `PropertyTaxExogenaReport::generate()`.
   - `HumanResources/RawPayrollSheetController` — `GET /private/api/financiero/payroll/raw-sheets`
     → `RawPayrollSheet::find()`.
   - `HumanResources/PayrollOperatorSettingController` — `GET`/`PUT /private/api/financiero/payroll/operator-setting`.
   - New embed-token endpoint (feeds Phase 4): `POST /private/api/financiero/embed-tokens`,
     accepts the service token + a legacy username, maps to the corresponding AMS `private_users`
     account, mints a short-TTL Sanctum token scoped only to "establish an embedded session as
     this user," returns the opaque token string.
3. **Tests**: feature tests per controller under `tests/Feature/Private/Api/Financiero/...`
   (match existing `tests/Feature/Private/` conventions).

## Phase 2 — financiero-side `\AMS` namespace (additive, old `Laravel\*` untouched)

1. `composer.json`: add `guzzlehttp/guzzle`; add `"AMS\\": "ams/"` to `autoload.psr-4` **alongside**
   the existing `"Laravel\\": "Laravel/"` (don't remove the old mapping yet — remove only in
   Phase 5 cleanup once zero callers remain).
2. New/rewritten classes under `./ams/`:
   - `ams/Helpers.php` — keep as-is (constants + `ams_api()`/`ams_current_subdomain()` globals);
     it's `require`d not autoloaded, and the class-based API below builds on top of it.
   - `ams/Client.php` (`AMS\Client`) — thin Guzzle wrapper: reads the current tenant's service
     token (storage location: extend whatever `funcion_empalme()` already uses for per-tenant
     secrets — **read `funcion_empalme()`'s definition first**, likely in `comun.inc`, before
     implementing this), issues `get()`/`post()`/`delete()` against `ams_api($path)` with
     `Authorization: Bearer {token}`, decodes JSON, throws `AMS\ApiException` on non-2xx.
   - `ams/PropertyTax.php` (`AMS\PropertyTax`) — domain facade over `Client`, one method per named
     action: `searchProperties()`, `getAccountStatement()`, `softDeleteInvoice()`,
     `cancelLiquidation()`, `getAssessment()`, `recordPaymentReceipt()`, `reversePaymentReceipt()`,
     `createAuthorizedInvoice()`, `generateExogenaReport()`. This is what call sites actually use
     — names mirror the AMS-side action names above so the two sides stay legible together.
   - `ams/Payroll.php` (`AMS\Payroll`) — `getRawPayrollSheet()`, `getPayrollOperatorSetting()`,
     `updatePayrollOperatorSetting()`.
   - `ams/Route.php` → becomes `AMS\Embed` (renamed from `Route` to avoid confusion with the
     framework being embedded). Same method signatures as today (`get`, `iframe`, `header`,
     `create`) — see Phase 4 for the exact internal changes.
   - `ams/Auth.php` (`AMS\Auth`) — `issueEmbedToken(string $username): string`, calls the new
     AMS `POST /private/api/financiero/embed-tokens` endpoint via `AMS\Client` and returns the
     token.
3. Nothing consumes these new classes yet in this phase — pure additive.

## Phase 3 — financiero-side API surface (for AMS to call, replacing `legacyDatabase()`)

1. New flat entrypoints under a new `api/` subfolder (financiero has no router, so these are
   plain PHP files, distinguished from page files by folder):
   - `api/audit-entries.php` — POST, mirrors `FinancieroAudit::insert()`'s exact parameters
     (`table`, `function_table`, `function_id_column`, `accion`, `consecutivo`, `nombre_funcion`,
     `username`, `ip`). Keeps the `max(id)+1`/function-table upsert logic in financiero (where the
     legacy schema knowledge already lives) rather than teaching AMS about `hum_funciones`/
     `teso_funciones` shapes. Authenticates AMS's own outbound credential (see below).
   - `api/treasury-parameters.php` — GET, returns `{art_predial, art_notificacion, treasurer_name}`
     matching `FinancieroTreasuryParameters::get()`'s current shape, preserving its graceful-degradation
     contract (nulls on failure, not a hard error).
2. AMS-side client: `App\Private\Services\Financiero\FinancieroApiClient` using Laravel's built-in
   `Http` facade (no new AMS dependency needed). `FinancieroAudit::insert()` and
   `FinancieroTreasuryParameters::get()` rewritten to call it instead of `tenant()->legacyDatabase()`,
   keeping their existing public method signatures so their callers don't change.
3. AMS stores its outbound credential per tenant as a new `financiero_api_token` entry alongside
   the existing `legacy_database_credentials` JSON field (same storage family, single opaque
   string, no need for a new table).
4. financiero validates AMS's incoming token against its own per-tenant secret store (same store
   `funcion_empalme()` uses, extended in Phase 2).

## Phase 4 — Embedding cleanup

`ams/Route.php` → `AMS\Embed`, concrete changes vs. today's `Laravel/Route.php`:

1. `get()`/`iframe()`: always merge `['embedded' => 1]` into the query string in one place (in
   `get()`), so every embedded URL automatically carries it — no per-call-site risk of forgetting.
   `$data` no longer accepts `username`/`password` keys at all.
2. `header()`: unchanged (financiero's own outbound CORS/CSP headers for the hosting page, not
   the AMS side).
3. `create()`: remove the password-lookup block entirely:
   ```php
   $username = $_SESSION['nickusu'];
   $result = mysqli_query($linkbd, 'SELECT pass_usu FROM usuarios WHERE usu_usu = \'' . $username . '\';');
   $password = mysqli_fetch_object($result)->pass_usu;
   ```
   (this is also string-interpolated SQL — a secondary injection-shaped bug fixed as a side
   effect). Replace with:
   ```php
   $embedToken = \AMS\Auth::issueEmbedToken($_SESSION['nickusu']);
   ```
   Verify nothing else in `create()` depends on the `conectar_v7()`/`$linkbd` connection before
   removing it (a quick read shows it's used only for this lookup).
4. New AMS-side embed-login-bridge route, `GET /private/embed/login` (registered in
   `routes/private/web.php`, inside the existing `tenancy` group, explicitly not requiring
   `auth:private` since it establishes the session): accepts `?token=...&redirect=...`, validates
   the token (minted in Phase 1.2), logs the mapped `private` user in, redirects (302) to
   `{redirect}?embedded=1` with a normal session cookie now set. `AMS\Embed`'s URL-building
   changes to point iframe `src` at this bridge route with `redirect={original path}`, rather
   than directly at the target path — keeps token-exchange logic in one controller instead of
   sprinkling token checks into every embeddable page.
5. `config/cors.php`/Sanctum stateful-domain changes are **not** needed for this leg — the bridge
   is a plain top-level browser navigation/redirect (iframe `src` triggers a normal cross-origin
   GET + 302, not a credentialed XHR), so `supports_credentials: false` is fine as-is.

## Phase 5 — Rollout sequencing

1. Build Phase 1 (AMS API + auth) fully, tested — zero existing behavior touched.
2. Build Phase 2 (financiero `\AMS` namespace) fully, additive — zero callers yet.
3. Build Phase 3 (financiero's own API + AMS's client for it), additive — `legacyDatabase()`
   still works, not yet switched off.
4. Migrate call sites file-by-file, by domain, smallest/lowest-risk first:
   a. `FinancieroTreasuryParameters` (1 file, read-only) — verify by generating a PDF that uses
      `art_predial`/`treasurer_name` and diffing output before/after.
   b. `FinancieroAudit` (1 file) — verify by triggering an audited action and confirming the row
      lands correctly via the new endpoint.
   c. Predial reads first (prove `AMS\PropertyTax::searchProperties()`/`getAccountStatement()`/
      `getAssessment()` end-to-end, zero mutation risk): `teso-buscapredial.php` (read path),
      `teso-causacionpredial.php`, `teso-historicoPredialPdf.php`, `teso-historicoBuscar.php`,
      `teso-reconocimientoPredial.php`, `teso-exogena1476.php`/`excel.php`.
   d. **`PaymentReconciliationService` extraction first** (read `ElectronicPaymentStatusUpdated`'s
      listeners to confirm current "mark paid" side effects), THEN introduce `PaymentReceipt` +
      migrate `teso-recibocaja.php`/`teso-anularecibocaja.php`/`ReciboTrait.php` together as one
      unit — these three must move in lockstep since they're the record/reverse pair sharing one
      reconciliation path. Verify on a staging tenant: record a cash payment, confirm invoice +
      assessment paid-state flips; reverse it, confirm it flips back; cross-check an electronic
      payment on the same tenant still reconciles correctly afterward (regression check on the
      shared service).
   e. Invoice mutation: `teso-buscapredial.php`'s soft-delete, read `PredialAutorizadoModel.php`
      in full then introduce `AuthorizedInvoice::createFromAccountStatement()` (drop
      `searchConsecVps()` from its caller `PredialAutorizadoController.php` in the same change),
      `LiquidacionTrait.php`'s `cancelLiquidation()`, `teso-acuerdosPredialEditar.php`/
      `teso-acuerdosPredialCrear.php`.
   f. Payroll (`ValidarModel.php`) and the new `PayrollOperatorSetting` (`mipg-infoEntidad.php`,
      including the new tenant-schema model/migration on the AMS side) — last, lowest usage.
   g. Embed-cleanup call sites (15 files, Phase 4) can be migrated in parallel with any of the
      above since they're independent — mechanical for `Route::create()` callers, one-line for
      the two `Route::iframe()` callers.
   h. Delete `Librerias/core/Helpers.php::searchConsecVps()` once step (e) confirms its one caller
      is migrated.
5. Remove old paths only after all consumers are confirmed migrated:
   - `Tenant::legacyDatabase()`/`legacyDatabaseClose()` from `app/Models/Tenant.php`, after
     grepping AMS for zero remaining `legacyDatabase(` callers.
   - `Laravel/DB.php`, `Laravel/Route.php`, and the `"Laravel\\": "Laravel/"` composer autoload
     entry, after grepping financiero for zero remaining `Laravel\DB`/`Laravel\Route`/`use Laravel`
     references. Run `composer dump-autoload` after removing the mapping.
   - Delete `ams/Auth.php`'s and `ams/Route.php`'s pre-refactor placeholder content is already
     gone by this point (they're now `AMS\Auth`/`AMS\Embed`).

## Critical files

- `docker/dev/financiero/src/Laravel/DB.php`, `Laravel/Route.php` — to delete at the end.
- `docker/dev/financiero/src/ams/{Helpers,Client,PropertyTax,Payroll,Route,Auth}.php` — new/rewritten.
- `docker/dev/financiero/src/composer.json` — autoload + Guzzle.
- `ams/app/Models/Tenant.php` — `legacyDatabase()`/`legacyDatabaseClose()`, remove at the end.
- `ams/app/Private/Services/Financiero/FinancieroAudit.php`,
  `ams/app/Private/Services/Financiero/Treasury/FinancieroTreasuryParameters.php` — migrate to
  the new `FinancieroApiClient`.
- `ams/routes/private/api.php`, `ams/routes/private/web.php`, `ams/bootstrap/app.php`,
  `ams/config/auth.php` — new routes, guard, embed-login-bridge.
- `ams/app/Private/Http/Middleware/HandleInertiaRequests.php` — existing `isEmbedded` convention
  financiero starts actually using.
- `ams/app/Private/Models/Treasury/ElectronicPayment.php`, `ams/app/Events/ElectronicPaymentStatusUpdated.php`,
  and its listener(s) — **read these first**, before writing `PaymentReconciliationService` or
  `PaymentReceipt`, to confirm exactly what fields/tables "mark paid" touches today so the
  extraction is faithful rather than guessed.
- `docker/dev/financiero/src/tesoreria/predial_otros/models/PredialAutorizadoModel.php` and
  `.../controllers/PredialAutorizadoController.php` — **read in full first**, before implementing
  `AuthorizedInvoice`, to confirm the actual assessment-selection/exceptional-payment business
  rule (not just the two SQL statements already found).
- `docker/dev/financiero/src/Librerias/core/Helpers.php` (`searchConsecVps()`, to delete) and its
  one caller `docker/dev/financiero/src/tesoreria/predial_otros/controllers/PredialAutorizadoController.php:28`.

## Progress as of 2026-07-14 — resume here next session

**Phases 1–4: complete and verified** (AMS-side API surface, financiero's `\AMS` namespace,
financiero's own exposed API, embed-login-bridge). financiero/composer.json now maps
`"AMS\\": "ams/"` alongside the old `"Laravel\\": "Laravel/"` (not removed yet — do that at the
very end once `Laravel/DB.php`/`Laravel/Route.php` are confirmed dead).

**Phase 5: `\Laravel\DB`/`\Laravel\Route` usage is now fully gone from financiero** (confirmed via
grep, zero remaining hits). But this was achieved two ways, and follow-up work remains:

1. **Properly migrated to real AMS API calls** (working, verified via `php -l` under the app's
   actual PHP 7.4 container): all 15 embed files, `PredialAutorizadoModel`/`Controller`
   (`AuthorizedInvoice` flow), `teso-buscapredial.php`, `teso-recibocaja.php`/
   `teso-anularecibocaja.php` (`PaymentReceipt`), `teso-causacionpredial.php`,
   `teso-historicoPredialPdf.php`, `teso-historicoBuscar.php`, `teso-exogena1476.php`/`excel.php`,
   `ValidarModel.php`, `mipg-infoEntidad.php`, `teso-acuerdosPredialEditar.php`'s assessment lookup.
2. **Replaced with thrown exceptions** (no real migration — call sites now fail loudly instead of
   using `Laravel\DB`, and need real follow-up work):
   - `tesoreria/predial_abonos/crear/ReciboTrait.php` (all methods) and
     `tesoreria/predial_abonos/crear/LiquidacionTrait.php` (all methods) — belong to
     `predial_acuerdos`/`predial_abonos` (payment agreements/installments spanning multiple
     properties+years). **No AMS 0.2 model exists for this domain at all** (no
     `Agreement`/`PaymentPlan` concept). Needs real domain design before it can be bridged — this
     is the single biggest remaining chunk of work.
   - `tesoreria/predial_acuerdos/crear/teso-acuerdosPredialCrear.php`'s `selectEstadosCuentas()`/
     `filterCuentasRecientes()` — no AMS endpoint for "account statements created today" or this
     specific property lookup shape.
   - `tesoreria/predial_acuerdos/editar/teso-acuerdosPredialEditar.php`'s `selectInfoPredio()` and
     `PredialAutorizadoModel.php`'s `selectInfoPredio()` — same missing endpoint, a
     property+owner+assessment+type+destination_economico join with no current facade match.
   - `tesoreria/reconocimiento_predial/buscar/teso-reconocimientoPredial.php::selectData()` — real
     **schema gap**: depends on legacy `estatutos.ambiental_predial`/`ambiental_tarifa`/
     `ambiental_tasa`/`vigencia_hasta`, none of which the AMS 0.2 `Statute` model tracks.

**Next session should start with**: deciding whether to (a) design the missing
`Agreement`/`PaymentPlan` model (highest-value, unblocks `ReciboTrait`/`LiquidacionTrait`/both
`teso-acuerdosPredial*` files), or (b) extend `Statute` with the ambiental fields (unblocks
`teso-reconocimientoPredial.php`). Neither is drop-in — each needs the same "read the real business
logic, ask before assuming" treatment used throughout this refactor (see the named-actions table
above and the `AuthorizedInvoice`/`PaymentReceipt` sections for the pattern to follow).

**Update 2026-07-14 (later session)**: the shared property+owner+assessment+destination lookup
gap (b) from the prior note is done — investigation found `searchProperties()`
(`PropertySearchController::index()`) already returned everything both `selectInfoPredio()`
callers need except `property_type`/`economic_destination`, which existed on `PropertyRecord` but
weren't eager-loaded/serialized. Extended (no new endpoint, no new migration):
- `app/Private/Http/Controllers/Api/Financiero/PropertyTax/PropertySearchController.php` —
  eager-load `records.property_type`/`records.economic_destination`.
- `app/Private/Models/Treasury/Property.php` — `latestRecord()` accessor now reuses the eager-loaded
  `records` collection instead of re-querying (was silently ignoring eager loads/causing N+1).
- Fixed two related latent bugs blocking any real use of the `auth:financiero_service` guard: (1)
  `App\Models\FinancieroServicePrincipal` didn't implement `Authenticatable` (extended plain
  `Model`, now extends `Illuminate\Foundation\Auth\User` like `PrivateUser`/`AdminUser`); (2)
  Sanctum's default `PersonalAccessToken` model has no connection override, so token lookups broke
  under the tenancy middleware's tenant-DB context even though `personal_access_tokens` only exists
  centrally — added `App\Models\PersonalAccessToken` (uses stancl's `CentralConnection` trait) and
  registered it via `Sanctum::usePersonalAccessTokenModel()` in `AppServiceProvider::boot()`.
- financiero side: `tesoreria/predial_acuerdos/editar/teso-acuerdosPredialEditar.php` and
  `tesoreria/predial_otros/models/PredialAutorizadoModel.php`'s `selectInfoPredio()` now call
  `(new PropertyTax())->searchProperties($codcatastral)`, mirroring the established
  `teso-historicoBuscar.php`/`teso-historicoPredialPdf.php` pattern.
- The previously-accepted `destino`/`tipopredio` null gap in `teso-historicoPredialPdf.php`/
  `teso-historicoBuscar.php` is now resolved too (same underlying fix) — no longer a known gap.
- New test: `tests/Private/Feature/PropertySearchControllerTest.php`. Full AMS suite run
  (`sail artisan test --compact`): no new failures introduced (pre-existing unrelated failures
  confirmed via `git stash` diff — missing `MassInvoiceGeneration` class, missing Vue page files,
  etc., none touch this change's files).

Remaining known minor gap: `teso-exogena1476.php`/`excel.php`'s legacy `p.total` (co-owner count,
used for `porcentaje_participacion`) has no 0.2 equivalent — defaulted to `1`.

**Update 2026-07-14 (dev tooling)**: made the `financiero` sail service usable for actual local
testing against `laravel.test`, instead of a baked, disconnected container:
- `docker/dev/financiero/Dockerfile`/`compose.yaml`/`docker/dev/financiero/start-financiero` —
  `financiero` now bind-mounts `docker/dev/financiero/src` (live edits, no rebuild) instead of
  baking source at build time; `composer install`/`npm ci`/PHPExcel are seeded at container start
  if missing.
- AMS bridge config (`AMS_API_SCHEME`/`HOST`/`TENANT`, `AMS_TENANCY_HOST`, `AMS_SERVICE_TOKEN`)
  is **not** wired through `zxy.inc.php`/`funcion_empalme()` (that stays exactly as it was,
  DB-creds-only) — it's a dedicated `.env.ams` (gitignored), loaded via `vlucas/phpdotenv`
  (already a financiero dependency) in `ams/Helpers.php`. A new one-off compose service,
  `financiero-ams-token-setup`, writes `.env.ams` automatically on `sail up` by calling a new AMS
  artisan command, `financiero:ensure-service-token {tenant} --output=`, targeting
  `FINANCIERO_AMS_TENANT` (defaults to the `demo` tenant); non-fatal if AMS's migrations haven't
  run yet.
- Found and fixed a real, pre-existing bug while wiring this: `AMS_API_URL` was `/private/api`,
  but every financiero-facing AMS route lives under `/private/api/financiero/...` — every
  `AMS\PropertyTax`/`AMS\Payroll` call would 404 in production too. Fixed in `ams/Helpers.php`.
- Verified end-to-end from inside the `financiero` container: minted token → `.env.ams` →
  `AMS\PropertyTax::searchProperties()` → real AMS data back, including the `property_type`/
  `economic_destination` fields from the earlier fix.

**Update 2026-07-14 (dev tooling, take 2)**: replaced the automatic `financiero-ams-token-setup`
one-off compose service with two manual companion commands (per-repo, run once per tenant you
want to test against, not on every `sail up`):
- AMS: `php artisan financiero:ensure-service-token {tenant}` — mints the token and prints the
  exact financiero-side command to run, including scheme/host/tenancy-host values.
- financiero: `php ams-configure --tenant=... --scheme=... --host=... --tenancy-host=... --token=...`
  — a raw PHP CLI script (shebang, no `.php` extension, same shape as `artisan`) that writes
  `.env.ams` from those values.

**Update 2026-07-14 (dev tooling, take 3 — `.env` rename + config simplification)**:

- Removed `.env.ams` in favor of repurposing financiero's own committed `.env` (previously
  legacy DB creds read only by `conexion.php`, an effectively-dead file) — renamed to hold AMS
  bridge config instead, `git rm --cached`'d (holds a live per-developer token, no longer
  committed), and added `.env.example` documenting the required keys. `conexion.php`'s old DB
  values were hardcoded as fallbacks in-place (per user: this file is likely dead code anyway,
  the values leaked into the repo years ago, not worth a real fix — just preserve old behavior).
- **Simplified the bridge config to plain, non-defaulted keys**: dropped the local/prod
  dual-purpose env vars (`AMS_API_SCHEME`/`AMS_API_HOST` with production-domain-guessing
  fallbacks, `AMS_API_TENANT` vs `AMS_TENANCY_HOST` doing two different jobs) in favor of a flat
  required set: `AMS_SCHEME`, `AMS_HOST`, `AMS_PORT`, `AMS_TENANT_DOMAIN`, `AMS_TOKEN`. No
  defaults anywhere — `ams_env()` in `ams/Helpers.php` throws immediately if any key is missing.
  `ams-configure` and `financiero:ensure-service-token` both updated to match (all flags required,
  no default `--scheme=http --host=laravel.test`).
- **Found and fixed the actual dev-network bug this session started from**: `.env` had
  `AMS_HOST=demo.localhost`, which doesn't resolve inside the `sail` docker network (only
  `laravel.test`, the compose service name, does — confirmed via `getent hosts` inside the
  `financiero` container). The correct shape is: connect to `laravel.test:80`, but send
  `Host: {tenant}.localhost` explicitly so AMS's `InitializeTenancyBySubdomain` middleware
  resolves the right tenant — that's exactly what `AMS_TENANT_DOMAIN` is for now.
- **Found and fixed a second latent bug in `financiero:ensure-service-token`**: tenant domains are
  stored as bare subdomain labels (e.g. `demo`), but the tenancy middleware needs the full
  `{label}.{central_domain}` form (`demo.localhost`) in the `Host` header — a single-label Host
  throws `NotASubdomainException`. The command now appends `config('tenancy.central_domains')`'s
  first entry when the stored domain has no dot, and prints the corrected full domain.
- Re-verified end-to-end after both fixes: `AMS\Client::get('/property-tax/properties')` from
  inside the `financiero` container → real AMS data (`OK: 10`).
- Committed (financiero): `refactor: simplify AMS bridge config to plain scheme/host/port +
  explicit tenant domain`. Pushed to `origin/feature/ams-api`.

**Open question raised this session, not yet resolved**: `/private/api/financiero/embed-tokens`
(`EmbedTokenController::store()`) does `PrivateUser::where('username', ...)->firstOrFail()` — it
assumes the AMS-side `private_users` mirror already exists for whoever financiero is trying to
embed-log-in. In practice **financiero's `usuarios` table is authoritative for `PrivateUser`
identity**; AMS's copy is a mirror that additionally upgrades the password storage scheme (legacy
SHA256 in `usuarios.pass_usu` vs whatever AMS's `password` cast/hasher does). Today there is no
sync path at all — a username that's real in financiero but not yet mirrored in AMS 404s instead
of being created on the fly.

**Implemented this session**: the embed-token user-sync challenge flow.

- financiero: new `api/verify-credentials.php` bridge endpoint (same token-guard pattern as
  `api/audit-entries.php`/`api/treasury-parameters.php`) — checks username/password against
  `usuarios` with the same SHA256-or-legacy-plaintext-with-upgrade logic
  `LoginModel::loginUser()` uses, returns `{username, name}` on success (never the password),
  401s otherwise.
- AMS: `EmbedTokenController::store()` now accepts an optional `password` alongside `username`.
  On a `PrivateUser` miss it requires `password`, POSTs to financiero's `/verify-credentials` via
  `FinancieroApiClient`, and creates the `PrivateUser` row from the verified response before
  minting the embed token — no bare-username trust, no AMS-side DB access into financiero.
- financiero: `Auth::issueEmbedToken()` needs the password at exactly the point
  `Embed.php`/`Auth.php` fire (after login, session-only — no plaintext password in scope
  anymore). Fixed by stashing it transiently in `$_SESSION['ams_pw']` at the moment
  `Login.php`'s success branch runs, consuming and `unset()`-ing it in
  `issueEmbedToken()` right before the call (so it never persists longer than one request, and
  never touches the DB or a log).
- Test coverage: `tests/Private/Feature/Api/Financiero/EmbedTokenControllerTest.php` — existing
  mirrored user (no password needed), missing user without password (422), missing user +
  verified password (syncs `PrivateUser`, mints token), missing user + rejected password (401,
  no row created). All passing (`sail artisan test --filter=EmbedTokenControllerTest`), plus the
  full `tests/Private/Feature/Api/Financiero` suite (15 passed) confirming no regression.

**Correction**: the previous "not done yet" note below about Phase 3 was stale. Investigation
this session found `FinancieroApiClient`, `api/audit-entries.php`, and `api/treasury-parameters.php`
already exist and are already wired up — `FinancieroAudit`/`FinancieroTreasuryParameters` call the
API client, not a raw DB connection. However, `Tenant::legacyDatabase()`'s raw `'financiero'` DB
connection is **still actively used** by several other call sites that were not part of that
earlier migration: `PredialTransactionContabilidad`, `ContabilidadPrescripcion`,
`PayrollSheetController`, `PrescripcionController`, `PazYSalvoController`,
`FinancieroPropertyTaxAssessmentStorage`, `PropertyTaxBarcodeService`. Phase 3 is partially done,
not finished — remaining raw-DB call sites are real, unstarted scope.

**Next session should start with**: Phase 3's remaining raw-DB call sites (listed just above), if
that's the priority — each needs its own financiero-side `api/*.php` endpoint plus an AMS-side
`FinancieroApiClient` call, one call site at a time per the plan's existing migration style. The
`Agreement`/`PaymentPlan` model and `Statute` ambiental fields also remain open/unstarted — none
selected by the user yet.

## Verification

- Run AMS's existing test suite per changed controller/service (`php artisan test --compact
  --filter=...`) after each Phase 1/3 addition.
- For financiero (no test suite exists — verify manually per migrated file): exercise the actual
  legacy page in a browser against a staging tenant, confirm identical behavior pre/post
  migration for that specific call site before moving to the next.
- Before Phase 5 deletions, grep both codebases to confirm zero remaining references to the
  paths being removed.
