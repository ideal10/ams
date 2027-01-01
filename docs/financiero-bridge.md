# Financiero Bridge

This is the feature guide for the AMS↔financiero HTTP bridge: what it is, how
each side is built, and how to extend it. For point-in-time status (what's
done, what's missing) see `current-state.md` ("Financiero Bridge"
section) and `gaps.md` §6/§7 — this file documents the pattern, those files
track progress against it.

## What It Replaces

financiero is this app's legacy predecessor (PHP, no framework, lives in its
own `ams/financiero` repo). Under v0.1, financiero and AMS shared data by
reaching directly into each other's MySQL databases
(`Tenant::legacyDatabase()` on the AMS side). That coupling is being replaced,
domain by domain, with authenticated HTTP APIs — each side owns its own
database and the other calls it over the network. See
`docs/superpowers/plans/2026-07-14-financiero-ams-bridge-refactor.md` for the
original design rationale.

Two independent directions exist, each with its own auth:

1. **financiero → AMS** (the main direction so far): financiero calls AMS's
   `/office/api/financiero/*` JSON API for property-tax and payroll data
   that now lives in AMS.
2. **AMS → financiero**: AMS calls a small set of endpoints financiero still
   exposes, for data that hasn't migrated yet (`FinancieroCashReceipt`, `FinancieroBankAccounts`) and to push accounting vouchers into it
   (`FinancieroForgivenessVoucher`, `FinancieroElectronicPaymentVoucher`).

There is also an **embed flow**: financiero renders AMS pages inside an
iframe so staff don't need two separate UIs during the migration.

## AMS Side (this repo)

### Auth

- Guard `financiero_service` (`config/auth.php`), backed by
  `App\Models\FinancieroServicePrincipal` — a **central**-schema model, one
  row per tenant, using Sanctum's `HasApiTokens`. Tokens carry scoped
  abilities: `property-tax:read`, `property-tax:write`, `payroll:read`,
  `payroll:write`, `embed-login:write`. A principal only works on the host of
  the tenant it was minted for (`EnsureFinancieroPrincipalBelongsToTenant`).
- Every bridge controller action checks its ability explicitly, e.g.
  `$request->user()->tokenCan('property-tax:read') || abort(403);` — the
  guard alone does not imply an ability.

### Routes and controllers

- All routes live in `routes/office/api.php`, under
  `Route::name('financiero.')->prefix('financiero')->middleware(['auth:financiero_service', 'throttle:financiero-api'])`.
- Controllers live under
  `app/Office/Http/Controllers/Api/Financiero/{PropertyTax,HumanResources}/`,
  one class per resource (`PropertySearchController`,
  `AccountStatementController`, `AgreementController`, etc. — see
  `routes/office/api.php` for the full current list).
- Pattern for a typical read endpoint (`PropertyOwnerController::index()`):
  1. check the token ability;
  2. `$request->validate([...])`;
  3. query through normal Eloquent models/scopes — no bridge-specific
     persistence layer, these are plain Laravel resource controllers;
  4. `response()->json(...)` (plain arrays/collections, not API Resources, is
     the convention here — follow the existing controllers rather than
     introducing `JsonResource` classes for this surface unless asked).
- Rate limiting: `throttle:financiero-api` on the whole route group.

### Adding a new financiero-facing endpoint

1. Add the route under the existing `financiero.` group in
   `routes/office/api.php`, inside the right `property-tax`/`payroll`
   prefix.
2. Add a controller under
   `app/Office/Http/Controllers/Api/Financiero/{PropertyTax,HumanResources}/`.
   Check `tokenCan()` for the right ability first (add a new ability string
   only if none of the existing three fit — that's a config change in
   `config/auth.php` provider tokens, coordinate with whoever mints
   financiero's token).
3. Write a feature test under `tests/Office/Feature/Api/Financiero/` — see
   `tests/Office/Feature/PropertySearchControllerTest.php` for the pattern of
   authenticating as a real `FinancieroServicePrincipal` bearer token (not
   `Sanctum::actingAs()`), which is what caught a real auth bug during the
   2026-07-27 audit (`gaps.md` §9).
4. Add the corresponding method to the financiero-side client (see below) —
   the AMS route is useless to financiero until something in `ams/` calls it.
5. Update `gaps.md` §6/§8 (or the relevant test-coverage table) so status
   tracking stays accurate — don't leave new endpoints undocumented there.

### AMS → financiero direction

- `FinancieroApiClient` (HTTP client, not raw DB) is the AMS-side equivalent
  for calls going the other way. It currently backs the payroll sheets' audit lines (`/payroll-sheet-audit`),
  `FinancieroForgivenessVoucher` (`/forgiveness-vouchers`) and
  `FinancieroElectronicPaymentVoucher` (`/electronic-payment-voucher`) and
  `FinancieroPropertyTaxLiquidation` (`/property-tax-liquidations`, and
  `/property-tax-liquidation-state` on an old Financiero; a **transitional
  mirror**, see below) and
  `FinancieroIcaLiquidation` (`/ica-pending-liquidations`,
  `/ica-electronic-payment-voucher`; see below). Follow the same client-wrapper pattern used
  there for any new AMS → financiero call — do not add a new
  `Tenant::legacyDatabase()` call site; that mechanism is being phased out
  (see `gaps.md` §6 for the remaining call sites still on it).

### Features per tenant

The ledger ships turned off. It is a `TenantFeature` (Pennant, stored centrally,
scoped by tenant id), off until an operator turns it on for a tenant:

| Feature | Off (default) | On |
|---|---|---|
| `treasury-ledger` | No ledger rows are written; the taxpayer account screens answer 404 and the agreement page has no progress card | The ledger below is written and shown |

The bridge itself has no switch: every entity sends through the posting log below.
Which release each entity's Financiero runs is not a feature: AMS asks it (see
"What each Financiero can take").

- `php artisan tenants:feature` lists every tenant's features;
  `php artisan tenants:feature treasury-ledger --tenant=<id> --on` (or `--off`)
  switches one. Without `--tenant` it applies to every tenant.
- `FEATURES_FORCE_OFF=treasury-ledger` turns features off for every tenant,
  whatever was stored (a kill switch).
- Turn on `treasury-ledger` and then run `treasury:backfill-agreement-ledger`. The
  ledger's backfill and repair commands skip tenants with it off.

### What each Financiero can take

`BridgeHealth` asks `GET /api/health` and keeps the answer in the tenant's single
`financiero_bridge_state` row: the contract it speaks and its `capabilities`. It
asks before the first message ever sent, every five minutes with the maintenance, and at
once when an answer does not fit what it knew. An answer that is not a health
keeps the last known value and records why (`check_error`).

- **Contract 1** answers every message with one envelope: `ok`, `outcome`, `code`,
  `message`. A message is done only with a 2xx, `ok: true` and one of its own
  outcomes. A `code` says what to do by its prefix: `temporary.*` is tried again,
  `config.*` stops the entity's messages, `data.*` needs staff.
- **Contract 0** is any Financiero from before the envelope. It is judged by status
  and by the keys it already had, never by the text of an error (`BridgeAnswer`).
- What an older Financiero would get wrong waits in `waiting` and leaves by itself
  once health reports the capability: an electronic payment's reversal
  (`electronic_reversal`) and any voucher booked again after a reversal
  (`booking_cycles`). So does a payroll audit line it may already have, since it adds
  one on every call, and a message whose endpoint it does not have.

The contract is a set of example files, the same in both repositories
(`tests/Fixtures/FinancieroBridge/v1` here, `tests/Fixtures/AmsBridge/v1` there).
Each message has a class in `app/Office/Services/Financiero/Bridge/Messages`; the
classes in `Services/Financiero/Treasury` build them and
`FinancieroApiClient::send()` sends them all. Changing an example means changing
both copies and the digest in both `Contract` classes.

### Posting log

Everything AMS owes Financiero is a row in `financiero_postings`
(`FinancieroPosting`), written in the same database transaction as the
payment or document it is about (an outbox), so a lost job never loses it. Each
posting has an operation (`voucher`, `voucher_reversal`, `manual_booking`, `sync`
for an invoice's copy, `audit` for a payroll sheet's audit line, `issue` and
`annulment` for the invoices Financiero asks for), a
status and a unique `idempotency_key` (`{morph}:{id}:{operation}:{cycle}`). The
cycle (`booking_cycle`) counts how many times the document was booked and
reversed before: a voucher and its reversal share one, and the next voucher (a
restored settlement, an electronic payment that succeeds again) has the next.
The posting's ledger transaction (`transaction_id`) is written after the payment
commits, so a posting can go out before it has one; it is linked once recorded.

| Status | Meaning |
|---|---|
| `pending`, `processing` | queued, being sent, or waiting for its next try (`next_attempt_at`) |
| `waiting` | the entity's Financiero cannot take it until it is updated (`capability`) |
| `posted` | Financiero confirmed it; `financiero_reference` keeps what it returned |
| `failed` | its data must be corrected; `error_code` and `last_error` say why |
| `skipped` | nothing left to send: the document was withdrawn before its voucher went out, or the reversal now covers it |
| `external` | already booked in Financiero (a cash-desk receipt, an abono recorded from Financiero) |
| `manual_required` | staff book it by hand: Financiero has no endpoint (ERP Agent `03`/`04`), or its document was withdrawn after staff had booked it by hand |
| `resolved` | booked by hand and confirmed in AMS |

`ProcessFinancieroPosting` sends a posting: it claims the row under a lock, has a
handler build the message (`AgreementPaymentVoucherHandler`,
`SettlementVoucherHandler`, `ElectronicPaymentVoucherHandler`, `InvoiceSyncHandler`,
`PayrollSheetAuditHandler`), stores its body,
sends it and writes down the answer. Each try is a `financiero_posting_attempts`
row (who triggered it, what was sent, the HTTP status, the answer). The legacy
`financiero_*` columns and the electronic payment `financiero_voucher` service data
entry are still written, so the existing badges keep working.

- **Retries** are driven by the row, not by the queue: 30 s, 2 min, 10 min, 30 min
  and then every hour, without limit. A `Retry-After` wins, up to a day. A posting
  that has not gone through in an hour is shown as needing attention.
- **The same content is sent again** while an earlier try may have been booked
  (`may_be_booked`): a lost answer, then a refused token, then a success all carry
  the first body. Only an answer that proves nothing was booked lets it be built
  again. Contract 0 compares nothing, so there it is always built again.
- **A misconfigured Financiero pauses the entity** (`config.*`: token, accounts). No
  other message leaves and no try is counted. Every five minutes the message that
  found out is sent again; when it gets any other answer the pause ends and the
  rest follow.

One document's postings reach Financiero in order
(`FinancieroPostingOrder`, checked when the job claims the row):

- when a payment or document is withdrawn (`FinancieroPostingRecorder::withdraw()`),
  a voucher that never started is called off (`skipped`) and no reversal is
  needed; one that was sent at least once, even if it failed, gets a
  `voucher_reversal` and is not sent again; one staff booked by hand gets a
  `manual_required` reversal;
- the reversal waits while its voucher may still be running in Financiero: until
  the voucher is `posted`, or 15 minutes after its last attempt when the outcome
  is unknown (a timeout, an error, a dead worker);
- the next voucher waits until the previous reversal is `posted`, or `resolved` by
  hand. A failed reversal therefore holds it back; retry it or book it by hand, and
  the voucher follows.

A posting that waits stays `pending` with no attempt: it is sent when the one
before it is done, or by the maintenance below.

- Postings have their own queue, `financiero`, and their own worker (`bridge` in
  `docker/deploy/supervisord.conf`, `BRIDGE_WORKERS` processes), so a mass
  generation on the default one never holds them back.
- `financiero:maintain` (every minute, on one server; formerly
  `treasury:dispatch-stalled-postings`, which still works) queues one
  `BridgeMaintenance` per active entity on that queue. It refreshes the health when
  it is older than five minutes, tries again the message that paused the entity,
  releases what was `waiting`, re-dispatches `pending` postings whose job was lost
  and `processing` ones stuck for more than 15 minutes (200 per run, oldest first),
  and has Financiero send what it owes AMS (`/ams-outbox-flush`, when it reports
  `outbox`), also while the entity is paused. It writes `worker_seen_at`: more than
  five minutes without it means the worker or the scheduler is down.
- `treasury:list-unposted-vouchers` lists the postings needing attention or
  stalled, plus legacy electronic payments that have no posting.
- `treasury:backfill-financiero-postings [--tenant=]` runs once per environment,
  right after the migrations and before traffic and workers return, for every active
  tenant. It creates postings for
  documents booked before the log, from the legacy columns and service data
  (idempotent; a document that already has a voucher or reversal posting is left
  alone). It sends nothing: what was never sent, and the reversal of an
  electronic payment that left `SUCCEEDED`, come out `failed` for staff to
  retry. **Drain the queue before running it** (see below). An abono with no
  sync columns comes out `external`: nothing on it tells one whose job was lost
  from one that came from Financiero.
- `treasury:freeze-document-amounts [--tenant=] [--dry-run]` runs after it, once per
  environment: it gives the unpaid documents from before the whole pesos their amounts
  per fiscal year, and sends the open invoices again. See
  `treasury-property-tax.md`, "Whole Pesos per Fiscal Year".
- Tesorería → Contabilización en Financiero lists the postings
  (`treasury.financiero_postings.view`). A posting that failed, waits or is stalled
  can be sent again (`treasury.financiero_postings.retry`); one that failed, waits
  or is manual can be marked as booked, with its Financiero reference and a note
  (`treasury.financiero_postings.resolve`). The dashboard counts the postings
  needing attention. The agreement screen's "Contabilidad" column shows each
  abono's posting with the same retry action.

The old `PostAgreementPaymentVoucher`, `PostSettlementVoucher`,
`PostElectronicPaymentVoucher` and `SyncPropertyTaxLiquidation` jobs remain for one
release, only as shims that queue a posting, so jobs already queued at deploy time
still run. If the backfill ran
while one was queued, its posting looks settled (`external` or `posted`) but has
no attempts, and the job sends it anyway
(`FinancieroPostingRecorder::queueFromLegacyJob()`); Financiero is idempotent.

### Messages from Financiero

Financiero sends AMS its cash receipts, the abonos it collects and the authorized
invoices a screen of its needs. One that speaks the contract (`X-Bridge-Contract`)
gives each message a key (`Idempotency-Key`, `fin:...`), and `InboundMessages` takes it
in two steps: the message is written in the posting log with `direction = 'in'` and
committed, then applied in a transaction that locks that row.

| Message | Route (`property-tax/...`) | Applied by |
|---|---|---|
| `payment_receipt`, `payment_receipt_reversal` | `POST payment-receipts`, `POST payment-receipt-reversals` | `CashReceipts` |
| `authorized_invoice`, `invoice_annulment` | `POST authorized-invoices`, `POST invoice-annulments` | `AuthorizedInvoices` |
| `agreement_payment`, `agreement_payment_reversal` | `POST agreement-payments`, `POST agreement-payment-reversals` | `AgreementPayments` |

- **Once each.** A message that was applied (`external`) gets the same answer again,
  with `replayed: true`; the same key with another content is a
  `data.idempotency_conflict`. A refused one is applied again when it comes back, so
  correcting the cause is enough. `data.*` leaves it `failed`, anything else `pending`.
  Only Financiero sends it again: AMS neither retries nor sweeps these rows.
- **The undo may come first.** A reversal or annulment that finds nothing answers
  `nothing_to_reverse` and stays as a mark: the message it undoes is then refused with
  `data.booking_reversed`. It looks for the message by key. Without one it looks for what
  an older release recorded, and never undoes another receipt of the same invoice.
- **A receipt pays the whole document.** `amount` is the document and `allocation` its
  amounts per year and concept, in whole pesos; `received` may differ only by
  `desk_fee` and `adjustment` (`short` or `excess`), and these three may have cents. A paid document answers `data.document_paid` with
  `paid_by`. One annulled takes only what was collected up to the day it was annulled,
  and that undoes the annulment.
- **A document with two payments stays paid** until both are undone
  (`PaymentReconciliationService::standingPayment()`).
- **Authorized invoices** are refused for years already paid, settled or in another
  pending invoice (`data.years_not_open`). `purpose: agreement_payment` leaves out the
  administrative charge, which agreements do not have.
- **Older releases** send no key and keep their answers. Their receipt may carry up to
  100,000 pesos above the document (Financiero's own fee) and, only on an authorized
  invoice, lack its administrative charge and a peso per year. What they sent is kept in
  the posting's `payload`. The same receipt again answers 200 with the first one; any
  other on a paid document is a 409.

Every error of these routes has the contract's envelope (`InboundErrors`), and an entity
may make 600 requests a minute.

### Who Financiero is told about (`user_document`)

Financiero writes an abono, forgiveness or exemption voucher, or reverses it, only
for a named user whose accounting period is open (`usuarios.cc_usu`, matched with
AMS's `identification_number`). `FinancieroPostingUser` picks the document to send:

1. whoever retries the posting from the postings screen;
2. else whoever made the change (`requested_by`, the staff user signed in when it was
   recorded). Postings from before that column use their ledger event
   (`treasury_ledger_events.created_by`), the creator on the document and the audit
   trail.

When neither has one, the field is left out and Financiero decides: a line that needs
it answers 422 and the posting ends `failed`. Complete that user's document, or have
another user retry. AMS takes it from Financiero: a user with none gets theirs the next
time they enter AMS from Financiero (`EmbedTokenController`). A user whose period is
closed gets a 422 too; open the period for them, or have someone with an open one retry
it. An abono or agreement undone through the bridge has no staff user, so its reversal
may wait for a staff retry.

A reversal is also refused (422) when the voucher has lines in a closed bank
reconciliation; it must be reopened in Financiero before retrying.

### Amounts are whole pesos

Every amount that crosses the bridge comes from the document's stored `year_amounts`
and is a whole number of pesos.

- A voucher whose payment, document total, years or details do not add up is not sent:
  its posting fails with `data.amount_mismatch` (`VoucherAmounts`). The abono that
  finishes an agreement must also have paid exactly what its years settle.
- An open invoice whose years do not add up is not synced. A paid or annulled one still
  goes out, because Financiero must learn its state; its latest year takes the difference.
- `account-statements` answers `year_amounts` per statement, with the names of
  `YearAmounts`. The agreement and authorized invoice endpoints charge those rows.
- `POST agreements` and `POST agreement-payments` require integers from a Financiero that
  sends `X-Bridge-Contract`. From an older one cents are accepted and rounded up, and
  the last installment takes the difference.

### Electronic payment vouchers and their reversal

Property tax (invoices, authorized invoices) and ICA payments are booked and
reversed automatically as they enter and leave `SUCCEEDED`:

- `POST api/electronic-payment-voucher.php` and
  `POST api/ica-electronic-payment-voucher.php` accept an integer
  `booking_cycle` (default 0). With an active booking they answer
  `already_processed`. If the latest booking was reversed, they book again only
  when `booking_cycle` is greater than the reversed one's; otherwise they book
  nothing and answer `{ok: true, already_reversed: true}`, so a late replay never
  books again. AMS treats that answer to a voucher of a succeeded payment as a
  failure, since nothing was booked.
- `POST api/electronic-payment-voucher-reversal.php`
  `{electronic_payment_id, booking_cycle}` undoes either kind. It answers
  `reversed`, `nothing_to_reverse` or `already_reversed`, and never touches a
  booking of a higher cycle.
- **Where this lives in Financiero.** Financiero's `main` (`092c2da5c`) moved its
  classes to `modules/` with Spanish names, so the booking registry is
  `Modules\Tesoreria\PagoElectronico\ContabilizacionRegistry` and the reversal is
  `PagoElectronicoReversal` (with `ReversalRefused`), all under
  `modules/Tesoreria/PagoElectronico/`. The closed-period check is
  `Modules\Contabilidad\PeriodoCerrado::isOpenForAnyone()` with
  `Modules\Contabilidad\Comprobante\WriteGuard::forAnyUser()`. The `api/*.php`
  endpoints keep their paths.
- **Closed accounting period.** A voucher is dated the day it is booked and is not
  checked; a reversal changes an older one and answers 422 when that date is
  closed. Without a `user_document` it needs the date open for at least one active
  Financiero user; with one, the date must be open for that user. To complete
  one: open the period in Financiero for someone, and have them retry it.
- **What counts as done.** See "What each Financiero can take". No call follows
  redirects, because Financiero answers an endpoint it does not have with a redirect
  to its home page (a 302, then a 200 login page), not a 404.
- A payment whose invoice was annulled (soft-deleted) meanwhile is still booked and
  reversed: the money was received. If the invoice row is gone, the posting fails.

ERP Agent `03`/`04` payments have no booking endpoint, so they stay as they were:
a `manual_required` booking, and nothing automatic if the payment is later undone.

Deploy order: AMS first. Against an older Financiero, first vouchers still go out
(it ignores the fields it does not know), and reversals and later vouchers wait until
it is updated.

**Both sides use `/office`.** The pinned Financiero (its `main` line) calls AMS
under `/office/api/financiero` and signs users in at `/office/embed/login`, which
is what AMS serves since the Office rename. Financiero's `master` line still calls
`/private/api/financiero` and gets a 404 here: move it to `main` together with
this release.

### Agreement payments (abonos)

AMS owns payment agreements (`Agreement`, `AgreementInstallment`,
`AgreementPayment`); Financiero keeps the accounting. Recording an abono in
the AMS screen queues a `voucher` posting (see "Posting log"), whose handler
calls `FinancieroAgreementPaymentVoucher` (two narrow endpoints, both idempotent on
the AMS payment `consecutive`):

- `POST api/agreement-payment-voucher.php` — stage 1: comprobante type 34,
  debit the bank (or `tesoparametros.cuentacaja` for cash) and credit
  `tesoparametros.cuentapuente`. Stage 2: for every fiscal year the payment
  brought to fully covered (`AgreementPayment::settled_years`, oldest year
  first, computed by `Agreement::coveredYears()`), one predial cash receipt
  built with `ContabilidadPredialShared.php` whose entries settle against the
  bridge account. Replays answer `already_processed` through
  `ams_agreement_payment_vouchers`.
- `POST api/agreement-payment-voucher-reversal.php` — voids the type 34
  comprobante and every receipt it created (`estado` 0 / `N`, budget lines
  removed). Only the latest active payment of an agreement can be reversed,
  because settled years assume the earlier payments stand.
- `GET api/treasury-bank-accounts.php` — the bank accounts the payment form
  offers (`FinancieroBankAccounts`); an empty list falls back to the tenant's
  default `bank_account`.

Payments that reach AMS through `api/…/agreement-payments` (the bridge used by
Financiero's retired abono pages) and the DFU backfill are created with
`syncToFinanciero: false`: their books already exist in Financiero, so their
posting is `external`. The outcome of each post is kept on the posting and
still mirrored on the payment (`financiero_synced_at`,
`financiero_receipt_ids`, `financiero_sync_error`). A reversal is queued when
the abono's voucher was sent at least once, and goes out in the order described
in "Posting log".

Deploy order: Financiero first (the endpoints), then AMS.

**While agreements are kept in Financiero** (until the agreement endpoints above
reach production), Financiero's abono screen records abonos against its own
`tesoacuerdopredial` and settles the fiscal years an abono brings to fully paid
through endpoints AMS already has: `POST authorized-invoices` from the account
statement the agreement was made from (its consecutive is
`tesoacuerdopredial.recibo`) with only those years' assessments, then
`POST payment-receipts` with the local cash receipt number. Its consecutive is
the abono's `cierre` and the receipt's `id_recaudo`, and the mirror gives
Financiero the `tesoliquidapredial*` rows. A reversal checks the document
(`GET documents/{consecutive}`), then calls
`DELETE invoices/{consecutive}/payment-receipt` and `DELETE invoices/{consecutive}`.
That last call annuls the invoice. It answers 409 with the reason while the
invoice is paid or has an electronic payment in progress, so the receipt goes first.
See Financiero's `SettledYearsInvoice`.

### Agreement installments paid through eCollect

For tenants whose property tax payment agreements are still in Financiero,
`GET api/property-tax-agreement-installments.php?tercero=&idacuerdo=` is
read-only: the installment each open agreement has due (`tesoacuerdopredial`
`estado='S'`, `tesoacuerdopredial_pagos` covered in order by the active
`tesoabono` rows), for what the abonos leave of it. Only that oldest unpaid
installment is returned per agreement, never the whole plan, and installment
amounts are not checked against `valor_pago`. AMS answers eCollect
service code `04` from it and only records the payment as an
`ElectronicPayment`; there is no write endpoint, staff book the abono in
Financiero (see `treasury-property-tax.md`, "Financiero agreement
installments (service code `04`)").

### Other collections paid through eCollect

`GET api/other-collections-pending.php?tercero=&id_recaudo=` is read-only: the
*otros recaudos* (`tesorecaudos` `estado='S'`) a taxpayer can still pay, as
`{collections: [{id_recaudo, tercero, date, year, concept, total}]}`. AMS
answers eCollect service code `03` from it and only records the payment as an
`ElectronicPayment`; there is no write endpoint, staff book the cash receipt in
Financiero (see `treasury-property-tax.md`, "Financiero other collections
(service code `03`)").

### Industry and Commerce Tax (ICA) payments

ICA (`tesoindustria*`) has no AMS domain; Financiero liquidates it and books
its cash receipts. Two narrow endpoints serve eCollect's ERP Agent
(see `treasury-property-tax.md`, "Industry and Commerce Tax (ICA) over the
same endpoints"):

- `GET api/ica-pending-liquidations.php?tercero=&id_industria=` — read-only.
  Open (`estado='S'`, `tipo_mov='201'`) liquidations as the next installment
  due, with the installment value (`valortotal / ncuotas`). A liquidation whose
  figures cannot be reconciled for an online payment is left out.
- `POST api/ica-electronic-payment-voucher.php` — books the cash receipt
  (`tesoreciboscaja` tipo 2, comprobante tipo 5, `pptorecibocajappto`,
  `tesoreciboscaja_det`) and advances `tesoindustria` (`pagos`, `estado` P on
  the last installment) in one transaction, under a row lock. It recomputes the
  installment and answers 422 for a different amount, 409 when the
  liquidation is not open or not at that installment. Idempotent on
  `(electronic_payment_id, id_industria, installment)` through
  `ams_ica_payment_vouchers`.

The accounting rules live in
`financiero/Modelos/Tesoreria/Industria/ContabilidadIcaShared.php`, taken from
the clerk screen (`teso-recibocaja.php`, ICA branch) with these deliberate
differences: columns are read by name, every statement is prepared, every
component (interest and advance included) is divided by the number of
installments, the receipt id comes from `insert_id`, and figures that do not
reconcile with the amount paid are refused instead of absorbed by the rounding
adjustment. The receipt is for the installment, not the whole liquidation.

### Transitional mirror: `tesoliquidapredial*`

AMS invoices are mirrored into financiero's legacy `tesoliquidapredial` /
`_det` / `_desc` tables, keyed by the invoice `consecutive` (financiero's
`idpredial` is defined to match it). This replaces v0.1's `OldLiquidacion`.
Each change Financiero must see queues a posting (`FinancieroPostingRecorder::sync()`)
in its own transaction: an invoice issued, paid or unpaid
(`PaymentReconciliationService`), annulled or restored (`IsPayableInvoice`). Staff
cannot delete one: deleting annuls it, since its number stays in Financiero, in
barcodes and at the gateway.

- The posting is keyed `invoice:{consecutive}:sync:{revision}`. Its content
  (`FinancieroPropertyTaxLiquidation::message()`, with state `S`/`P`/`N`) is read when
  it goes out, so changes made before it leaves share its revision. A later change
  gets the next one and calls the earlier ones off (`skipped`).
- Financiero keeps the highest revision. If it answers `superseded` with one AMS never
  reached, AMS was restored from a backup: the invoice goes out again above it.
- An invoice whose property has no main owner, or one without an identification, is
  refused (`data.payer_missing`). It goes out again when an owner of the property is saved.
- A Financiero that does not report `invoice_state` (an old one, or one that speaks the
  contract but still writes every copy as open) takes it in two calls, content and then
  state (`OldInvoiceSync`). The state of a paid or annulled invoice is sent even when the
  content is refused.

`Invoice` and `AuthorizedInvoice` are both
mirrored: they share one consecutive series (see `HasConsecutive::nextConsecutive()`'s
`$siblings` param), so they never collide on `idpredial`; `Agreement` has its own
independent series and is not mirrored at all.

It exists only because `teso-recibocaja.php`, the `*-recibocaja-reflejar*` /
`presu-reflejarrecibosmasivo.php` pages and `ReconocimientoLiquidacionModel`
still read those tables. **Intent: AMS owns the invoice end to end.** Retire the
mirror by having those readers fetch the invoice from AMS (see `gaps.md` §6,
"Retire the `tesoliquidapredial*` mirror"), then delete the two
`api/property-tax-liquidation*.php` endpoints, the service, its handler and its messages.

### Read routes that replace the mirror and the gen-1 tables

financiero's pages read property tax data from these routes (all under
`financiero/property-tax`, `property-tax:read`) instead of the mirror and its
gen-1 tables. Money is sent as whole-peso strings and years use the names of
`App\Office\Services\Financiero\PropertyTax\YearAmounts` (`property`,
`fire_department`, `environmental`, each with `_interest` gross and
`_interest_discount`, plus `incentive_discount`, `street_lighting`,
`administrative_charge`, `total`), the same numbers the mirror writes.
`BridgePresenter` shapes every response.

| Route | Controller | For |
|---|---|---|
| `GET documents/{consecutive}` | `DocumentController@show` | One invoice or authorized invoice (shared series): state, payer, per-year amounts, previous/next consecutive |
| `POST documents/lookup` | `DocumentController@lookup` | Many documents by consecutive (`data`, `missing`), for receipt listings and re-post runs |
| `GET documents` | `DocumentController@index` | Documents by issue date, state and/or cadastral code, cursor-paginated |
| `POST agreement-payments/lookup`, `GET agreement-payments` | `AgreementPaymentReadController` | Agreement payments by consecutive or by payment date, with the years they settled |
| `GET property-debt`, `GET property-debts` | `PropertyDebtController` | What a property owes as of a date, calculated without persisting, one property or a code range (cursor-paginated) |
| `GET property-directory`, `POST property-directory/lookup`, `GET property-directory/history` | `PropertyDirectoryController` | Property search and master list, batch by codes with each year's state, one property's history |
| `GET settlements` | `SettlementReadController` | Forgiveness or exemptions created between two dates, with per-year amounts |

A property tax cash receipt's `id_recaudo` can be an invoice, an AMS agreement
payment or a gen-1 agreement, so financiero looks each kind up separately.
From a release before the contract, `POST payment-receipts` also takes
`financiero_receipt_number` and an optional `allocation` (fiscal_year, concept,
amount), which must add up to the amount and settle every year of the document:
partial payments are not supported. See "Messages from Financiero".

### Health checks and admin overview

Each direction has a cheap authenticated `/health` endpoint:
`GET /office/api/financiero/health` on AMS (financiero service token,
tenant-bound, no DB access) and `api/health.php` on financiero
(`ams_require_inbound_token()`, no DB access). AMS Admin → *Financiero Bridge*
(`/admin/financiero-bridge`) shows per-tenant config presence (never the
secret values), runs the AMS → financiero check, and can mint a new service
token (`MintFinancieroServiceToken`, shared with
`financiero:ensure-service-token`; the plaintext is shown once). Financiero
has the mirror page at `/administracion/sistema/ams-bridge/estado`
(superuser only, deliberately not in the menu) that checks financiero → AMS.
Both pages also edit their side's config, write-only: AMS stores each tenant's
`financiero_api_token`; financiero updates `AMS_SCHEME/HOST/PORT/TOKEN` in its
`.env` (leaving other lines untouched) and can generate a new
`AMS_INBOUND_TOKEN`, shown once, to paste into the AMS page.

### Embed login

- financiero mints a short-TTL (2-minute) Sanctum token via
  `EmbedTokenController::store()` (`POST /office/api/financiero/embed-tokens`,
  ability `embed-login`).
- `GET /office/embed/login` (`EmbedLoginController`, outside `auth:office`
  by design) redeems that token, logs the mapped `OfficeUser` in, and
  redirects to `{redirect}` (financiero puts `embedded=<its origin>` in it).
- financiero's `usuarios` table is still the identity source of truth;
  `OfficeUser` is a mirror. If AMS hasn't seen the user before,
  `EmbedTokenController` creates the mirror row directly from the identity
  fields financiero asserts in the request body (`identification_number`,
  `email`, `name`) — no credential challenge, since financiero is already an
  authenticated server-to-server caller at that point.

### Embed bridge (page and iframe behave as one)

financiero hosts each AMS module in one page, `/ams-{module}/<path>` for AMS
`/office/{module}/<path>` (`treasury`, `administration`). The `?embedded=`
value is financiero's origin: the only origin the iframe posts to and accepts
messages from, and only from `window.parent`
(`resources/js/shared/embed/bridge.ts`, installed by `office.ts`). Messages
carry `channel: "ams-embed"`.

- AMS → financiero: `navigated {url, title}` after every visit (and on load),
  `open {url, target}`, `new-window`, `duplicate-window`, `session-expired`
  (401/419 responses).
- financiero → AMS: `visit {url}` for browser back/forward.
- `?embedded` is kept on every Inertia visit by the bridge.

The action bar's "Nueva ventana" and "Duplicar ventana" buttons use these
messages; "Atrás" and "Buscar" are plain links to the parent page and the
Index of the current context (`ActionButtons` `back-href`/`search-href`).

New AMS modules (ICA Tax included, once implemented) are integrated the same
way, as one module page and one menu link in financiero, never one embed per
route. The financiero side is described in its `docs/ams-modules.md`. Gestión
humana still uses the older per-page wrapper.

## financiero Side (`ams/financiero` repo)

All bridge code on this side lives under the `\AMS` PHP namespace in `ams/`:

| File | Purpose |
|---|---|
| `ams/Client.php` | Low-level HTTP wrapper (Guzzle). Adds the bearer token, JSON-decodes responses, normalizes any failure into `ApiException`. |
| `ams/ApiException.php` | Thrown by `Client` on transport failure, non-2xx, or non-JSON body. Carries `statusCode` and decoded error body when available. |
| `ams/PropertyTax.php` | One method per property-tax endpoint (`searchProperties()`, `getAccountStatement()`, `createAgreement()`, etc.) — thin wrappers over `Client::get/post/put/delete()`. |
| `ams/Payroll.php` | Same pattern for payroll endpoints. |
| `ams/Auth.php` | `issueEmbedToken()` — calls `POST /embed-tokens` to mint the token used by the embed flow. |
| `ams/Embed.php` | Builds the embed iframe/URL, wraps the embed page shell, and renders a friendly fallback error page if AMS is unreachable (catches `ApiException`). |
| `ams/Helpers.php` | Config plumbing (`ams_env()`, `ams_api()`, `ams_tenant_host()`, `ams_service_token()`) and `ams_require_inbound_token()`, the guard for financiero's own inbound API surface. |

### Config

Bridge config lives in its own `.env` (see `.env.example`), loaded once by
`ams_load_env()` — separate from the legacy DB-credentials config path
(`zxy.inc.php`/`funcion_empalme()`). Required keys: `AMS_SCHEME`, `AMS_HOST`,
`AMS_PORT`, `AMS_TOKEN` (outbound bearer token financiero presents to AMS),
`AMS_INBOUND_TOKEN` (bearer token AMS must present back to financiero's
`api/*.php` surface). `ams_env()` throws immediately if any required key is
missing — there are no silent defaults.

Tenant resolution is provisional: `ams_tenant_host()` derives the tenant
subdomain from the current request's `Host` header and prefixes `AMS_HOST`
with it (e.g. `demo.` + `AMS_HOST`). This is a stand-in until AMS/financiero
have a real shared tenant-identification scheme.

### Calling a bridge endpoint from financiero code

```php
use AMS\PropertyTax;
use AMS\ApiException;

try {
    $result = (new PropertyTax)->getAccountStatement($consecutive);
} catch (ApiException $e) {
    // Degrade gracefully — log and show a friendly message, don't let this
    // propagate as an uncaught fatal. See gaps.md §6 for call sites that
    // still don't do this.
    error_log('AMS bridge call failed: ' . $e->getMessage());
    // ... friendly fallback UI ...
}
```

Every call into `\AMS\PropertyTax`/`\AMS\Payroll` can throw `ApiException`
(network failure, AMS 4xx/5xx, or malformed response) and **must** be wrapped
in a `try/catch` at the call site — `Client` does not swallow failures itself.
`gaps.md` §6 lists the pages still missing this; don't add a new unguarded
call site.

### Adding a new financiero-side bridge call

1. Add the AMS endpoint first (see "Adding a new financiero-facing endpoint"
   above) and confirm it with a request against a running AMS instance.
2. Add a method to `ams/PropertyTax.php` or `ams/Payroll.php` that calls
   `$this->client->get/post/put/delete()` with the right path — keep it a
   thin wrapper, no business logic in this class.
3. Wrap every call site that uses the new method in
   `try { ... } catch (\AMS\ApiException $e) { ... }`, matching the
   degradation style already used in `teso-buscapredial.php` or
   `Validar.php`'s `validData()` (fall back to an empty/default value and log,
   rather than letting the exception propagate).
4. There is no PHPUnit setup in the financiero repo yet, so this can't be
   covered by an automated test today — that's a known gap (`gaps.md` §6).
   Manually exercise the page/flow before considering the change done.

### Exposing a new financiero endpoint to AMS (the other direction)

1. Add a plain PHP script under `api/` (see `api/payroll-sheet-audit.php` for
   the current pattern) that calls `ams_require_inbound_token()` first, before
   touching any request data.
2. Have `FinancieroApiClient` (AMS side) call it, following the existing
   message classes and posting log rather than adding
   a new raw `Tenant::legacyDatabase()` read.
