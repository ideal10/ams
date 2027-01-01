# Financiero Bridge

This is the feature guide for the AMS↔financiero HTTP bridge: what it is, how
each side is built, what to do when something fails, and how to extend it. Status
(done, missing) is in `current-state.md` and `gaps.md` §6.

| You want to | Read |
|---|---|
| Know why a document is not in Financiero | "Runbook" |
| Know what a code means, or the fields of a message | "Contract reference" |
| Send Financiero something new | "Adding a message" |
| Let Financiero read something new from AMS | "Adding a route for Financiero" |
| Check an entity before or after a release | "Commands" and `deployment.md` |
| Try both applications together | "Tests" |

## What It Replaces

financiero is this app's legacy predecessor (PHP, no framework, the `financiero`
submodule). Under v0.1, financiero and AMS reached directly into each other's MySQL
databases (`Tenant::legacyDatabase()` on the AMS side). Now each side owns its
database and the other calls it over HTTP.

Two independent directions exist, each with its own auth:

1. **financiero → AMS**: financiero calls `/office/api/financiero/*` to read property
   tax and payroll data, and to tell AMS of its cash receipts and abonos.
2. **AMS → financiero**: AMS sends **messages** (invoices, vouchers, their reversals,
   audit lines), each a row in the posting log, and **reads** what still lives there
   (bank accounts, ICA, open years, the dependencies and who works in them, the
   processes and the quality documents).

There is also an **embed flow**: financiero renders AMS pages inside an
iframe so staff don't need two separate UIs during the migration.

## AMS Side (this repo)

### Auth

- Guard `financiero_service` (`config/auth.php`), backed by
  `App\Models\FinancieroServicePrincipal` — a **central**-schema model, one
  row per tenant, using Sanctum's `HasApiTokens`. Tokens carry scoped
  abilities: `property-tax:read`, `property-tax:write`, `payroll:read`,
  `payroll:write`, `embed-login:write`, `content:read`. A principal only works on the host of
  the tenant it was minted for (`EnsureFinancieroPrincipalBelongsToTenant`).
- Every bridge controller action checks its ability explicitly, e.g.
  `$request->user()->tokenCan('property-tax:read') || abort(403);` — the
  guard alone does not imply an ability.

### Routes and controllers

- All routes live in `routes/office/financiero.php`, under
  `Route::name('financiero.')->prefix('financiero')->middleware([LimitFinancieroTokenAttempts::class, 'auth:financiero_service', EnsureFinancieroPrincipalBelongsToTenant::class, SerializeMoneyAsWholeUnits::class, 'throttle:financiero-api'])`.
- Controllers live under
  `app/Office/Http/Controllers/Api/Financiero/{Content,PropertyTax,HumanResources}/`,
  one class per resource (`PropertySearchController`,
  `AccountStatementController`, `AgreementController`, etc. — see
  `routes/office/financiero.php` for the full current list).
- Pattern for a typical read endpoint (`PropertyOwnerController::index()`):
  1. check the token ability;
  2. `$request->validate([...])`;
  3. query through normal Eloquent models/scopes — no bridge-specific
     persistence layer, these are plain Laravel resource controllers;
  4. `response()->json(...)` (plain arrays/collections, not API Resources, is
     the convention here — follow the existing controllers rather than
     introducing `JsonResource` classes for this surface unless asked).
- Rate limiting, on the whole route group: `LimitFinancieroTokenAttempts`
  runs before the token is checked and allows a missing or wrong token 30
  requests a minute per IP (valid tokens are not counted); `throttle:financiero-api`
  then allows 600 requests a minute per entity, and a separate 600 for `content`.

### Adding a route for Financiero

1. Add the route under the existing `financiero.` group in
   `routes/office/financiero.php`, inside the right prefix
   (`content`/`property-tax`/`payroll`).
2. Add a controller under
   `app/Office/Http/Controllers/Api/Financiero/{PropertyTax,HumanResources}/`.
   Check `tokenCan()` for the right ability first (add a new ability string
   only if none of the existing ones fits: list it in
   `MintFinancieroServiceToken::ABILITIES` and add it to the tokens already
   minted in a central migration, as `content:read` did, so no entity has to
   mint its token again).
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

Everything that talks to Financiero is in `app/Office/Services/Financiero`, over
`FinancieroApiClient`. `BridgeBoundaryTest` fails when an HTTP call, the client or
`Tenant::legacyDatabase()` is used anywhere else, and lists the exceptions.

- **Messages** change something there. Each is a class in `Bridge/Messages` and a row
  in the posting log, sent by `FinancieroApiClient::send()`, which never throws for what
  Financiero answers. `TercerosSave` and `QualityProcessesSave` are the exceptions: staff
  wait for the answer and are told when nothing was saved, so they leave no row to be sent
  again later. `QualityProcessesSave` has no example file in the contract yet:
  `QualityProcessesSaveTest` holds its shape.
- **Reads** use `get()`. They fail fast (5 s to connect, 10 s in all) and throw for
  anything that is not a 2xx with JSON. Each says what happens without an answer:
  `FinancieroBankAccounts` offers the entity's own account; `FinancieroPayroll` lets a
  payroll sheet neither be created nor voided, because nobody can tell whether the year
  is open or the payroll approved.

`FinancieroPayroll` asks `/open-years` and `/payroll-approvals`. An entity whose
Financiero does not report `open_years` still reads `admbloqueoanio` from its database
(`PayrollSheetController::openYearsOfOldFinanciero()`); that goes once every entity does.

The dependencies and employees (`/organization`), the processes (`/quality-processes`)
and the quality documents are read from any Financiero that has the endpoint, whatever
contract it speaks. One without it redirects, which is an outage as any other.

### Adding a message

1. `vendor/bin/sail artisan make:bridge-message PropertyAppraisal` writes the message,
   its handler, its example file and its test, and prints the steps below.
2. Write its fields, in the order they travel. Amounts are whole pesos as strings,
   days are `Y-m-d` in Bogotá; a float is refused. Complete the example with its own
   refusals: staff read `message`, so it names what is wrong.
3. Add the class to `Contract::MESSAGES` and its handler to `FinancieroPostingHandlers`.
   `ContractTest` and `FinancieroMessagesTest` then cover it: its shape, each listed
   answer, and each way an answer can be lost.
4. Queue it with a method of `FinancieroPostingRecorder`, in the transaction of what
   it tells. Its key must be the same however often it is queued.
5. `vendor/bin/sail artisan financiero:refresh-contract` works out the hashes, the
   digest and the reference below. A new code also needs its advice in `BridgeCode`.
6. In Financiero: copy the example files and the digest, write `api/<endpoint>.php` with
   `AmsEndpoint::post()` and its logic in `modules/`, and report the capability in its
   health. Until an entity's Financiero reports it, the message waits by itself.
7. Add the flow to `tests/Bridge`.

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

The processes are written only to a Financiero that reports `quality`
(`QualityProcessesSave`). With any other, AMS reads them but refuses to save them or
take them over, and saves nothing of its own.

The contract is a set of example files, the same in both repositories
(`tests/Fixtures/FinancieroBridge/v1` here, `tests/Fixtures/AmsBridge/v1` there).
Each message has a class in `app/Office/Services/Financiero/Bridge/Messages`; the
classes in `Services/Financiero/Treasury` build them and
`FinancieroApiClient::send()` sends them all. Changing an example means running
`financiero:refresh-contract` and copying the files and the digest to Financiero.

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
  and that suspends the annulment: once no payment of the document stands, it is annulled
  again, with its first date, and Financiero's copy is too.
- **A document with two payments stays paid** until both are undone
  (`PaymentReconciliationService::standingPayment()`).
- **Abonos are reversed newest first** (`AgreementPayment::reverse()`, whoever asks). An
  older one answers 409 `data.not_latest_payment`, on the keyed route and on
  `DELETE agreement-payments/{consecutive}`. One already reversed answers as it did,
  whatever was paid later.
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

### Daily comparison

Every night at 02:30 (`financiero:compare --queue`), for each entity whose Financiero
reports `bridge_records`, `CompareWithFinanciero` reads what Financiero holds of the
invoices, the bookings and the cash receipts, and compares it with AMS in both
directions. What it finds is a row in `financiero_differences`.

| Difference | What it takes |
|---|---|
| `invoice_missing`, `invoice_state`, `invoice_amount` | AMS sends the copy again by itself, once. The copy of an invoice AMS never sent waits for approval |
| `booking_missing` | approval: it is booked again in the same cycle |
| `booking_reversed_only_there` | approval: it is booked again in the next cycle |
| `booking_active_after_reversal` | approval: its reversal is sent again |
| `booking_amount`, `debit_not_receipt`, `receipt_unknown_to_ams`, `payment_without_receipt`, `double_receipt`, `double_payment`, `invoice_only_in_financiero`, `agreement_bridge_not_zero` | somebody corrects it, on the side that is wrong |

- What changed in the last 15 minutes, or has a message on its way, is left for the next
  day. What AMS already shows as failed is not repeated, except a voucher refused with
  `data.booking_reversed`: no retry books it, so it is approved here.
- A difference is `repaired` when its message ends booked, and `gone` when it is not
  found again. One that was `dismissed` comes back only if it changes, and one whose
  repair ended and changed nothing is open again, for staff.
- A document annulled or restored after the comparison is not repaired from it: the next
  one judges it again.
- Only one entity is compared at a time, so the other `bridge` worker keeps sending.
- Nothing is approved in a closed period: a booking is first asked for with
  `X-Bridge-Dry-Run`, which books nothing. A reversal has no dry run, so one in a closed
  period fails when it is sent.
- Approving and dismissing are in `FinancieroDifferences`; they have no screen yet.

### Commands

| Command | For |
|---|---|
| `financiero:doctor [--tenant=]` | One line for each thing the bridge needs (domain, both tokens, contract, capabilities, database, accounts, period, worker, pause, bank account), with what to do. Ends with an error when something is broken |
| `financiero:replay <posting>` or `--tenant= --code= [--since=]` | Sends again what failed, as the screen's retry does. `--dry-run` shows the lines Financiero would book, and sends nothing |
| `financiero:compare [--tenant=] [--from=]` | Prints the differences now. `--repair` also writes them down and sends the wrong copies again |
| `financiero:past-data-report [--tenant=] [--from=] [--out=]` | Groups, for staff, what went wrong before the log. Numbers and ids only. Needs the backfill first, and the user's yes on production |
| `financiero:maintain` | The scheduler's, every minute |
| `treasury:list-unposted-vouchers` | What needs attention, in the terminal |
| `make:bridge-message`, `financiero:refresh-contract` | For developers: see "Adding a message" |

### Runbook

Start with `financiero:doctor --tenant=<id>`. Then, by what somebody reports:

| Symptom | Look at | Do |
|---|---|---|
| Nothing of an entity reaches Financiero | `financiero:doctor`: "Envíos" and "Proceso de envíos" | Paused: set up what it names; within five minutes it goes on by itself. No worker: start the `bridge` worker and the scheduler |
| One invoice is not at the cash desk | Its `sync` posting, by number, in Contabilización en Financiero | `data.payer_missing`: give the property a main owner with an identification; it goes out by itself. No posting at all: it is from before the log, and the nightly comparison lists it for approval |
| A payment is not in the books | Its `voucher` posting: the code says what to do (reference below) | Correct the cause and retry. Booked by hand in Financiero: mark it as registered, never retry it |
| Many failed for the same reason | The code, for example `data.period_closed` | Correct it, try one with `financiero:replay <id> --dry-run`, then `financiero:replay --tenant=<id> --code=data.period_closed` |
| "Espera actualización de Financiero" | `capability` of the posting | Update that entity's Financiero and sign in to it once; it goes out by itself |
| A receipt of the desk does not show in AMS | `financiero:doctor`: "Avisos de Financiero a AMS"; in Financiero, `ams_salidas` | `revisar`: AMS refused it, and its code says why. `pendiente`: it is sent every minute, so check the worker |
| A document was paid twice | `double_receipt`, `double_payment` or `data.document_paid` | Decide which one stays, and annul the other where it was made. The document stays paid until both are undone |
| The voucher was annulled by hand in Financiero | `booking_reversed_only_there` of the night after | Approve it to book it again, or withdraw the document in AMS |
| A reversal is refused | `data.period_closed`, or a closed bank reconciliation | Open the period or the reconciliation in Financiero, then retry as somebody who may write in it |
| AMS or Financiero was restored from a backup | `financiero:compare` | Run it **before** issuing or collecting anything, then again with `--repair` |
| Financiero went back to an older release | `financiero:doctor`: "Contrato" and "Capacidades" | Nothing: what it cannot take waits, and the rest goes on |
| Support asks what was sent | The attempts of the posting: content, answer and `correlation_id` | The same `correlation_id` is in Financiero's log |

### Contract reference

<!-- contract:start -->
Written by `financiero:refresh-contract`: change the message classes or the example files, not this part.

#### What AMS sends

| Message | Endpoint | Done when | Needs | Dry run |
| --- | --- | --- | --- | --- |
| `invoice_sync` | `/property-tax-liquidations` | `synced`, `superseded` | — | no |
| `invoice_sync_deleted` | `/property-tax-liquidations` | `synced`, `superseded` | — | no |
| `electronic_payment_voucher` | `/electronic-payment-voucher` | `booked` | `booking_cycles` from the second cycle on | yes |
| `electronic_payment_voucher_reversal` | `/electronic-payment-voucher-reversal` | `reversed`, `nothing_to_reverse` | `electronic_reversal` | no |
| `ica_electronic_payment_voucher` | `/ica-electronic-payment-voucher` | `booked` | `booking_cycles` from the second cycle on | no |
| `agreement_payment_voucher` | `/agreement-payment-voucher` | `booked` | `booking_cycles` from the second cycle on | yes |
| `agreement_payment_voucher_reversal` | `/agreement-payment-voucher-reversal` | `reversed`, `nothing_to_reverse` | — | no |
| `forgiveness_voucher` | `/forgiveness-vouchers` | `booked` | `booking_cycles` from the second cycle on | yes |
| `forgiveness_voucher_reversal` | `/forgiveness-voucher-reversal` | `reversed`, `nothing_to_reverse` | — | no |
| `exemption_voucher` | `/exemption-vouchers` | `booked` | `booking_cycles` from the second cycle on | yes |
| `exemption_voucher_reversal` | `/exemption-voucher-reversal` | `reversed`, `nothing_to_reverse` | — | no |
| `payroll_sheet_audit` | `/payroll-sheet-audit` | `recorded` | — | no |
| `ica_tax_posting` | `/ica-tax-posting` | `booked` | `ica_tax_posting` | yes |
| `ica_tax_posting_receipt` | `/ica-tax-posting` | `booked` | `ica_tax_posting` | yes |

Their fields, in order (`?` may be empty):

- `invoice_sync`: `document_type` string, `document_id` ?string, `consecutive` int, `revision` int, `state` string, `cadastral_code` ?string, `payer_identification` ?string, `owner_order` ?int, `owner_total` ?int, `issued_at` string, `due_date` ?string, `concept` string, `property_tax_rate` string, `total` string, `user` string, `years` array.
- `invoice_sync_deleted`: `document_type` string, `document_id` ?string, `consecutive` int, `revision` int, `state` string, `deleted` bool.
- `electronic_payment_voucher`: `electronic_payment_id` string, `booking_cycle` int, `payable_type` string, `payable_consecutive` int, `cadastral_code` ?string, `payer_identification` ?string, `payment_provider` ?string, `amount` string, `paid_on` string, `debit_account` ?string, `administrative_charge` string, `assessments` array, `user_document` ?string.
- `electronic_payment_voucher_reversal`: `electronic_payment_id` string, `booking_cycle` int, `user_document` ?string.
- `ica_electronic_payment_voucher`: `electronic_payment_id` string, `booking_cycle` int, `payment_provider` ?string, `id_industria` int, `installment` int, `amount` string, `paid_on` string, `debit_account` ?string, `user_document` ?string.
- `agreement_payment_voucher`: `payment_consecutive` int, `booking_cycle` int, `agreement_consecutive` int, `cadastral_code` ?string, `payer_identification` ?string, `amount` string, `paid_on` string, `concept` string, `payment_method` string, `debit_account` ?string, `settled_assessments` array, `agreement` array, `user_document` ?string.
- `agreement_payment_voucher_reversal`: `payment_consecutive` int, `booking_cycle` int, `user_document` ?string.
- `forgiveness_voucher`: `forgiveness_consecutive` int, `booking_cycle` int, `cadastral_code` ?string, `owner_identification` ?string, `date` string, `amount` string, `assessments` array, `user_document` ?string.
- `forgiveness_voucher_reversal`: `forgiveness_consecutive` int, `booking_cycle` int, `user_document` ?string.
- `exemption_voucher`: `kind` string, `voucher_type` int, `exemption_consecutive` int, `booking_cycle` int, `cadastral_code` ?string, `owner_identification` ?string, `date` string, `amount` string, `assessments` array, `user_document` ?string.
- `exemption_voucher_reversal`: `kind` string, `exemption_consecutive` int, `booking_cycle` int, `user_document` ?string.
- `payroll_sheet_audit`: `accion` string, `payroll_sheet_id` int, `username` string, `ip` string, `occurred_at` string.
- `ica_tax_posting`: `posting_key` string, `operation` string, `date` string, `tercero` string, `declaration` array, `replaces_number` ?int, `lines` array, `rounding_adjustment` string, `favor_balance` string, `total` string, `user_document` ?string.
- `ica_tax_posting_receipt`: `posting_key` string, `operation` string, `date` string, `tercero` string, `declaration` array, `slip` array, `debit_account` ?string, `lines` array, `rounding_adjustment` string, `total` string, `user_document` ?string.

#### What AMS reads, and what Financiero sends or reads

| Example file | Who calls | Call |
| --- | --- | --- |
| `agreement_payment` | Financiero | `POST /office/api/financiero/property-tax/agreement-payments` |
| `agreement_payment_reversal` | Financiero | `POST /office/api/financiero/property-tax/agreement-payment-reversals` |
| `authorized_invoice` | Financiero | `POST /office/api/financiero/property-tax/authorized-invoices` |
| `bridge_records` | AMS | `GET /api/bridge-records` |
| `document` | Financiero | `GET /office/api/financiero/property-tax/documents/1201` |
| `health_ams` | Financiero | `GET /office/api/financiero/health` |
| `health_financiero` | AMS | `GET /api/health` |
| `ica_tax_posting_favor` | AMS | `POST /api/ica-tax-posting` |
| `invoice_annulment` | Financiero | `POST /office/api/financiero/property-tax/invoice-annulments` |
| `open_years` | AMS | `GET /api/open-years` |
| `outbox_flush` | AMS | `POST /api/ams-outbox-flush` |
| `payment_receipt` | Financiero | `POST /office/api/financiero/property-tax/payment-receipts` |
| `payment_receipt_reversal` | Financiero | `POST /office/api/financiero/property-tax/payment-receipt-reversals` |
| `payment_receipt_short` | Financiero | `POST /office/api/financiero/property-tax/payment-receipts` |
| `payroll_approvals` | AMS | `GET /api/payroll-approvals` |
| `terceros_save` | AMS | `POST /api/terceros-save` |

#### Codes, and what staff are told to do

| Code | Advice |
| --- | --- |
| `temporary.unreachable` | AMS lo intenta de nuevo por sí solo. Si dura más de una hora, revise que Financiero esté encendido y que su dirección sea la correcta. |
| `temporary.unreadable` | AMS lo intenta de nuevo por sí solo. Si sigue, algo entre las dos aplicaciones responde en lugar de Financiero: avise a soporte. |
| `temporary.rate_limited` | AMS lo intenta de nuevo por sí solo, cuando Financiero lo permita. |
| `temporary.database_unavailable` | AMS lo intenta de nuevo por sí solo. Si dura más de una hora, revise la base de datos de Financiero. |
| `temporary.internal` | AMS lo intenta de nuevo por sí solo. Si sigue, avise a soporte con el número de correlación. |
| `config.token_missing` | Guarde en AMS y en Financiero el mismo token de la entidad. Los envíos siguen solos al corregirlo. |
| `config.token_invalid` | Guarde en AMS y en Financiero el mismo token de la entidad. Los envíos siguen solos al corregirlo. |
| `config.tenant_unknown` | Revise el dominio de la entidad en AMS y su registro en Financiero. Los envíos siguen solos al corregirlo. |
| `config.endpoint_missing` | Actualice el Financiero de la entidad. El mensaje sale solo cuando pueda recibirlo. |
| `config.accounts_missing` | Configure en Financiero las cuentas que nombra el mensaje. Los envíos siguen solos al corregirlo. |
| `data.payload_invalid` | Revise los datos del documento que nombra el mensaje, corríjalos y reintente. |
| `data.amount_mismatch` | Las vigencias del documento no suman su total. Si no está pagado, anúlelo y expídalo de nuevo; si ya se pagó, regístrelo a mano en Financiero. |
| `data.payer_missing` | Asigne el propietario principal del predio, con su identificación. Las facturas salen solas al guardarlo; lo demás se reintenta. |
| `data.user_missing` | Su usuario no tiene el mismo número de identificación en las dos aplicaciones. Corríjalo, o pida a otra persona que reintente. |
| `data.period_closed` | Abra el periodo en Financiero, o pida a alguien que pueda escribir en él que reintente. |
| `data.years_not_open` | Alguna vigencia del documento ya no está abierta. Revise qué la pagó o la cerró antes de reintentar. |
| `data.document_missing` | El documento ya no existe donde se buscó. Compruebe su número; si se eliminó, no hay nada que enviar. |
| `data.idempotency_conflict` | Ya se contabilizó con otros valores. Compare los dos antes de hacer nada, y avise a soporte. |
| `data.booking_reversed` | Financiero ya lo tiene reversado en este ciclo. Espere la comparación de la noche y apruebe allí que se contabilice de nuevo. |
| `data.document_number_taken` | Ese número es de otro documento en Financiero. Avise a soporte. |
| `data.document_paid` | El documento ya tiene otro pago: se cobró dos veces. Decida cuál queda, y anule o devuelva el otro. |
| `data.document_annulled` | El documento está anulado, así que no se puede pagar. Revise el recibo que lo cobró. |
| `data.installment_not_open` | Esa cuota ya está pagada o no es del acuerdo. Revise los abonos del acuerdo. |
| `data.not_latest_payment` | El acuerdo tiene un abono posterior que sigue activo. Reverse primero ese, y después este. |
| `data.receipt_ambiguous` | Hay más de un recibo que podría ser. Anule desde AMS el que corresponda. |
| `data.conflict` | Lea el mensaje, compruebe en Financiero si ya está contabilizado y reintente, o márquelo como registrado. |
| `data.unclassified` | Lea el mensaje, compruebe en Financiero si ya está contabilizado y reintente, o márquelo como registrado. |
<!-- contract:end -->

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
  `ams_agreement_payment_vouchers`. The voucher takes the abono's number, or the next free
  one when the cash desk has that one; the answer says which (`tipo_comp`, `numerotipo`),
  and the agreement's page shows it.
- `POST api/agreement-payment-voucher-reversal.php` — voids the type 34
  comprobante and every receipt it created (`estado` 0 / `N`; the budget lines
  stay, and the reports leave them out). Only the latest active payment of an agreement can be reversed,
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
`tesoacuerdopredial`, and settles the years an abono brings to fully paid with an
authorized invoice of AMS: it asks for one of only those years
(`authorized_invoice`, `purpose: agreement_payment`) and then tells AMS of its cash
receipt (`payment_receipt`). Before asking it queues the annulment of that invoice,
which leaves by itself if the abono is never saved. Undoing the abono sends the
receipt's reversal and then the annulment. See Financiero's `FacturaVigenciasSaldadas`.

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

With the `ica-tax` feature on, AMS has the returns and the slips, and
`POST /api/ica-tax-posting` books them: what each operation books is in
[treasury-ica-tax.md](treasury-ica-tax.md), "What is sent to Financiero".

- The void of a return and the void of a slip's receipt are both the
  `ica_tax_posting` message with `operation: void`. Each names the voucher of
  its own cycle in `reverses_posting_key`, sent or not.
- The comparison reads the amount of a return as its line 40, or for a
  correction the difference with the version it replaces. A replaced version
  still stands there: its correction only booked the difference.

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

### Help and general publications (`content`)

Ideal 10 writes them once, in the Admin (Financiero › Ayuda and Publicaciones),
for the users of every Financiero. Until `feature/ideal10-site-merge` they were
served by ideal-10.com with an API and tokens of its own; they are part of the
bridge now, with the entity's own token and the `content:read` ability.

| Route under `/office/api/financiero` | Answers |
|---|---|
| `GET content/help/modules` | The help modules with their published articles, in order |
| `GET content/help/articles/{slug}` | One published article as HTML |
| `GET content/help/search?q=` | Published articles whose title or text matches |
| `GET content/publications` | The general publications within their dates today, newest first |
| `GET content/publications/{id}` | One of them |

- It is **central** content, the same for every entity. The request runs with the
  tenant's database active, so the models (`App\Site\Models\{HelpModule,HelpArticle,Publication}`)
  use `CentralConnection`, and image addresses use the central host (`app.url`).
- `?financiero_modules=1,4` limits the help to the Financiero modules the user can
  open (`App\FinancieroModules` lists their ids); the general help is always there.
- A failure must not break Financiero's pages: `ams/Content.php` there gives up
  after 3 seconds connecting or 10 in all, and reports every failure as
  `ContentUnavailable`. The help shows a notice, and the home page shows without the
  general publications. An entity without a configured bridge sees neither.
- **Deploy AMS before Financiero** for this: a Financiero that reads the content
  here gets a 404 from an AMS without these routes.

### Health checks and admin overview

Each direction has a cheap authenticated `/health` endpoint:
`GET /office/api/financiero/health` on AMS (financiero service token,
tenant-bound, no DB access) and `api/health.php` on financiero, which also says
whether its database answers, what accounts are missing and what it still owes AMS
(`Modules\Tesoreria\PuenteAms\Salud`). AMS Admin → *Financiero Bridge*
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
- Files are downloaded with `downloadFile()` of the bridge, which fetches them
  from the page. A plain `<a download>` in the iframe is requested without the
  partitioned session cookie, so the browser saves the login page instead.

The action bar's "Nueva ventana" and "Duplicar ventana" buttons use these
messages; "Atrás" and "Buscar" are plain links to the parent page and the
Index of the current context (`ActionButtons` `back-href`/`search-href`).

New AMS modules (ICA Tax included) are integrated the same
way, as one module page and one menu link in financiero, never one embed per
route. The financiero side is described in its `docs/ams-modules.md`. Gestión
humana still uses the older per-page wrapper.

## financiero Side (`ams/financiero` repo)

All bridge code on this side lives under the `\AMS` PHP namespace in `ams/`:

| File | Purpose |
|---|---|
| `ams/Client.php` | Reads AMS. Adds the bearer token, JSON-decodes responses, normalizes any failure into `ApiException`. |
| `ams/BridgeClient.php`, `ams/BridgeAnswer.php` | Sends the messages of the outbox (`ams_salidas`) with the contract's headers, and judges their answers. |
| `ams/ApiException.php` | Thrown by `Client` on transport failure, non-2xx, or non-JSON body. Carries `statusCode` and decoded error body when available. |
| `ams/PropertyTax.php` | One method per property-tax endpoint (`searchProperties()`, `getAccountStatement()`, `createAgreement()`, etc.) — thin wrappers over `Client::get/post/put/delete()`. |
| `ams/Payroll.php` | Same pattern for payroll endpoints. |
| `ams/Content.php` | The help and the general publications, for `App\Help` and `App\Home`. Short timeouts, and every failure is a `ContentUnavailable`. On the companion `feature/ideal10-site-merge` and above. |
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

1. Add the AMS endpoint first (see "Adding a route for Financiero"
   above) and confirm it with a request against a running AMS instance.
2. Add a method to `ams/PropertyTax.php` or `ams/Payroll.php` that calls
   `$this->client->get/post/put/delete()` with the right path — keep it a
   thin wrapper, no business logic in this class.
3. Wrap every call site that uses the new method in
   `try { ... } catch (\AMS\ApiException $e) { ... }`, matching the
   degradation style already used in `teso-buscapredial.php` or
   `Validar.php`'s `validData()` (fall back to an empty/default value and log,
   rather than letting the exception propagate).
4. Cover it with a test (`FakesAmsAnswers` plays AMS). To **tell** AMS something, use
   the outbox instead (`SalidasRepository`): see Financiero's `docs/architecture.md`.

## Tests

- **AMS alone** plays Financiero with the example files: `ContractTest` (the files, byte
  for byte those of the submodule), `FinancieroMessagesTest` (each message with each
  answer), `SendingTest`, `ComparisonTest`, `ToolsTest` and the `Inbound*Test` ones, in
  `tests/Office/Feature/FinancieroBridge`. A new case usually needs only
  `$this->financieroSpeaks(capabilities: [...])` and an example.
- **Financiero alone** plays AMS the same way, in `tests/Unit/Http/Ams*Test.php`.
- **Both, for real:** `just test-bridge` runs `tests/Bridge`, outside the default suites.
  It serves the submodule and AMS on throwaway databases, with a cable between them that
  a test cuts before the message arrives or before its answer comes back
  (`loseNextCallTo()`, `loseNextAnswerFrom()`). `assertEverythingIsTold()` ends each flow:
  nothing is left to send on either side, and the comparison of the next night finds
  nothing. Run it after any change to the contract or to what is booked, on either side.
  `SignInTest` is the sign-in with the IDEAL.10 account, as browsers see it (`Browser`):
  registering by ID number, proving the old user, the approval in Admin, and going back to
  passwords. Run it after any change to the issuer or to Financiero's `app/Identity`.
