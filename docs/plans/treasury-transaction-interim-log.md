# Treasury interim transaction log (ledger + Financiero posting log)

> From `feature/entity-portals` on, the paths and names below use the Office names: `app/Office`,
> `tests/Office`, `resources/js/office`, `office_users`, guard `office`, route names `office.*`,
> `/office/api`, and `tenants:run office:sync-permissions`. The ledger and posting models also
> have morph aliases there; see `docs/plans/entity-portals.md`, "Treasury ledger (restack of
> 2026-12-17)".

## Context

Once a payment reaches Financiero's Contabilidad it is final, and Contabilidad only knows an
amount was paid. AMS currently has no record of its own between "payment happened" and
"voucher booked":

- **No balances.** Debt ending is a flag pair on `property_records` (`paid_at`, `settled_by`). Partial
  payments, overpayments (saldo a favor) and post-adjustment debt (saldo en contra) cannot be
  represented (`docs/gaps.md` §12).
- **No breakdown for agreement payments.** `AgreementPayment::record()` only counts *whole* years
  covered, oldest first (`Agreement::coveredYears()`). The part of an abono that falls inside a year
  sits in Financiero's bridge account with no concept split.
- **Posting status is stored three different ways, with no retry.**
  - `financiero_*` columns on `AgreementPayment`, `Forgiveness` and `Exemption`.
  - A JSON `service_data` log on `ElectronicPayment`. The receipt ids Financiero returns are dropped.
  - Nothing at all for ERP Agent `03`/`04`, which staff book by hand.
  - Jobs retry 5 times, then only log. There is no retry permission, route or screen; the only report
    is `treasury:list-unposted-vouchers`.

**Outcome.** Two things that every money flow writes:

1. **Ledger.** An append-only ledger of treasury transactions on per-taxpayer accounts, broken down by
   year and concept. It is the source of truth for what each payment paid, and it is extensible to ICA.
2. **Posting log.** One Financiero posting log: one row per outbound or external booking, with its
   attempts, a status, an idempotency key, and a permitted retry/resolve action.

## Decisions (confirmed)

- **Accounts** are keyed by (taxpayer identification, tax type). Tax types: `property_tax`, `ica`.
  Property tax lines still carry the property, record, fiscal year and concept, so per-property and
  per-agreement figures can be derived.
- **Imputation follows ET art. 804.**
  - Oldest year first.
  - Within a year: sanctions/charges (administrative charge), then interest concepts, then capital
    concepts, each in a fixed concept order.
  - Anything left over becomes a `credit_balance` line (saldo a favor).
- **Scope.** This branch covers agreement abonos, electronic payments (eCollect/Wompi and ERP Agent
  01/02, with 03/04 tracked as manual postings), settlements (forgiveness/exemption), and cash-desk
  receipts (already booked in Financiero, recorded as external).
- **Rollout runs alongside the current flags.**
  - `paid_at` / `settled_by` and the debt calculation stay as they are. The calculation moves onto the
    ledger in a later branch, after backfill and comparison.
  - The `financiero_*` columns keep being written, so the existing badges keep working; they are dropped
    in a later branch.
- **The Financiero HTTP contracts do not change.** Payloads stay as they are, so nothing changes in the
  `financiero` repo or submodule. The breakdown lives in AMS.

## Setup

- Create the worktree:
  `git worktree add .claude/worktrees/treasury-transaction-interim-log -b feature/treasury-transaction-interim-log main`
  (already ignored via `.git/info/exclude`).
  - Copy `.env`.
  - Run `vendor/bin/sail composer install` and `npm ci` there.
  - Stop the main checkout's Sail first, or set `APP_PORT`/`FORWARD_DB_PORT` and `COMPOSE_PROJECT_NAME`, to avoid port clashes.
- The laravel-boost MCP server is currently failing to connect. Read the migrations directly instead
  of using `database-schema`, and run `search-docs` once it is back.

## Schema (new incremental tenant migrations in `database/migrations/tenant/`)

1. **`taxpayer_accounts`**
   - Columns: ulid `id`, `taxpayer_identification` (indexed), `tax_type` (string enum),
     `taxpayer_name` (nullable), timestamps.
   - Unique on (`taxpayer_identification`, `tax_type`).
   - The balance is derived from the lines, not stored.
2. **`treasury_transactions`** (header, append-only)
   - Columns: ulid, `consecutive`, `taxpayer_account_id`, `kind`, `nullableUlidMorphs('source')`,
     `amount` decimal(29,2), `occurred_on` date, `reverses_transaction_id` (nullable self-FK),
     `created_by` (FK `private_users`, nullable), `notes` (nullable), timestamps.
   - `kind` values: charge, payment, settlement, reversal, adjustment.
   - The `source` morph points to the `AgreementPayment`, `ElectronicPayment`, `PaymentReceipt`,
     `Forgiveness`, `Exemption` or `Agreement`.
   - **Idempotency:** unique on (`source_type`, `source_id`, `kind`). Recording the same event twice is a no-op.
3. **`treasury_transaction_lines`**
   - Columns: bigint id, `transaction_id`, `property_id` / `property_record_id` (nullable), `fiscal_year`
     (nullable), `concept` (string enum), signed `amount` decimal(29,2).
   - Sign convention: a positive amount increases what the taxpayer owes; a negative amount reduces it.
   - Indexes: (`property_record_id`, `concept`) and (`fiscal_year`).
4. **`financiero_postings`**
   - Columns: ulid, `transaction_id` (nullable FK), `ulidMorphs('postable')`, `operation`, `status`,
     `idempotency_key` (unique), `attempts` int, `next_attempt_at` / `last_attempted_at` / `posted_at`
     (nullable), `financiero_reference` json (receipt ids / voucher number), `last_error` text,
     `resolved_by` (nullable), timestamps.
   - `operation` values: `voucher`, `voucher_reversal`, `manual_booking`.
   - `status` values: `pending`, `processing`, `posted`, `failed`, `external`, `manual_required`, `resolved`.
   - Idempotency key examples: `agreement-payment:{consecutive}:voucher`,
     `electronic-payment:{id}:voucher`, `forgiveness:{consecutive}:voucher_reversal`.
5. **`financiero_posting_attempts`**
   - Columns: bigint id, `posting_id`, `started_at`, `finished_at`, `outcome` (posted/failed),
     `error`, `response` json, `triggered_by` (nullable `private_users` FK; null = queue/scheduler).

**Enums** (`app/Private/Enums/Treasury/Ledger/`):
- `TaxType`, `TransactionKind`, `LedgerConcept`.
  - `LedgerConcept` reuses the vocabulary of `YearAmounts::ALLOCATABLE`: `property`, `property_interest`,
    `fire_department`(`_interest`), `environmental`(`_interest`), `street_lighting`,
    `administrative_charge`.
  - It adds `ica`, `ica_interest` and `credit_balance`.
  - It has an `imputationOrder()` method encoding art. 804.
- `FinancieroPostingStatus` and `FinancieroPostingOperation`, with Spanish `label()` methods (pattern:
  `PropertyMutationStatus`).

**Models:**
- `App\Private\Models\Treasury\Ledger\{TaxpayerAccount, Transaction, TransactionLine}`.
- `App\Private\Models\Treasury\Financiero\{FinancieroPosting, FinancieroPostingAttempt}`.
- Follow the existing model conventions: explicit `$table`, `MoneyCast`, `@property` docblocks,
  `HasUlids`, and `HasConsecutive` on `Transaction`.
- Ledger and posting models go into `AuditCoverageTest::EXCLUDED` with a reason: they are append-only
  or are themselves a log.
- Add factories under `database/factories/Private/Models/Treasury/...`.

## Services (`app/Private/Services/Treasury/Ledger/`)

- **`TreasuryLedger`** is the only writer.
  - `charge(source, account, lines)`, `pay(source, account, amount, openItems)`, `settle(...)`,
    `reverse(Transaction)`, `adjust(...)` (no UI yet).
  - Each runs in a `DB::transaction`, and each `firstOrCreate`s on the source+kind key.
  - `reverse` writes the negated lines, linked through `reverses_transaction_id`.
- **`ImputationAllocator`**. A pure class, unit tested without the DB.
  - Input: an amount and a list of open items (year, concept, outstanding).
  - Output: allocation lines in art. 804 order, plus a `credit_balance` remainder.
- **`TaxpayerAccountResolver`** finds or creates the account.
  - Property tax: from the payer or owner identification already sent to Financiero (`payer_identification`
    in `FinancieroElectronicPaymentVoucher` and `FinancieroAgreementPaymentVoucher`).
  - ICA: from `IcaPayment::taxpayer_identification`.
- **`AssessmentLedgerLines`** turns a document's `Assessment`/`AssessmentDetail` rows into per-year,
  per-concept charge lines, net of discounts.
  - Totals are reconciled the same way as `FinancieroElectronicPaymentVoucher::reconcileDetailTotals()`.
    Extract that into a shared helper rather than duplicating it.
- **`AgreementLedger`** (or methods on `TreasuryLedger`):
  - It charges the agreement's frozen assessments when the agreement is created.
  - Outstanding per (year, concept) is charge lines minus the payment lines whose source is that
    agreement's payments.
  - It gives the agreement screen its progress table.

## Posting log (`app/Private/Services/Treasury/Financiero/`, `app/Private/Jobs/Treasury/`)

- **`FinancieroPostingRecorder::queue(postable, operation, key, transaction)`** creates the posting row
  inside the same DB transaction as the payment (outbox), then dispatches `ProcessFinancieroPosting`
  with `afterCommit()`.
  - Because of this, a lost dispatch never loses the record.
  - If a row with the same key already exists, it returns that row.
- **`ProcessFinancieroPosting(FinancieroPosting)`** is a single job that replaces `PostAgreementPaymentVoucher`,
  `PostElectronicPaymentVoucher` and `PostSettlementVoucher`.
  - Keep the same `$tries`/`backoff`, and the SyncJob handling from `PostAgreementPaymentVoucher.php`.
  - It locks the row (`lockForUpdate`) and skips it unless it is `pending`/`failed`, or `processing`
    and stale (> 15 min).
  - It writes an attempt row, then delegates to a handler.
  - On success it sets `posted`, `posted_at` and `financiero_reference`, and still mirrors the legacy
    `financiero_*` columns / `service_data` entry so existing badges and `treasury:list-unposted-vouchers`
    keep working.
  - On failure it sets `failed` and `last_error`. `failed()` leaves the posting `failed`.
- **Handlers** implement `FinancieroPostingHandler`.
  - The three handlers: `AgreementPaymentVoucherHandler`, `ElectronicPaymentVoucherHandler` (property
    tax and ICA branches), and `SettlementVoucherHandler`.
  - Each wraps the existing `FinancieroAgreementPaymentVoucher`, `FinancieroElectronicPaymentVoucher`,
    `FinancieroIcaLiquidation::postVoucher()` and `FinancieroForgivenessVoucher`/`FinancieroExemptionVoucher`.
  - Financiero is already idempotent on the same keys, so a retry after an unclear failure is safe.
- **Scheduled sweep `treasury:dispatch-stale-postings`** (`routes/console.php`, every 15 min,
  per tenant like `ListUnpostedVouchers`) re-dispatches `pending` postings older than 10 minutes and
  stale `processing` ones.
- **`treasury:list-unposted-vouchers`** switches to reading `financiero_postings`.
- **`treasury:backfill-financiero-postings [--tenant=]`** creates posting rows from the existing
  `financiero_*` columns and `service_data` `financiero_voucher` entries. It is idempotent on the key.

## Wiring each flow

| Flow | Ledger | Posting |
|---|---|---|
| Agreement created (`PropertyTaxDocumentGenerationService::createAgreementFromAccountStatement()`) | `charge` from the frozen assessments | — |
| Abono (`AgreementPayment::record()`) | `pay`, allocated against the agreement's outstanding items | `voucher` (when `syncToFinanciero`), otherwise `external` |
| Abono reversal (`AgreementPayment::reverse()`) | `reverse` | `voucher_reversal` (when the original was posted or failed, same rule as today) |
| Electronic payment SUCCEEDED (`ElectronicPayment::updateStatus()`, payable `Invoice`/`AuthorizedInvoice`) | `charge` + `pay` of the invoice's assessments | `voucher` |
| ICA via ERP Agent `02` | `charge` + `pay` on the `ica` account from the `IcaPayment` snapshot | `voucher` |
| ERP Agent `03`/`04` (`recordOtherCollection()` / `recordAgreementInstallment()`) | none (not AMS-owned debt) | `manual_booking` with status `manual_required` |
| Electronic payment leaving SUCCEEDED | `reverse` | `manual_booking` `manual_required` ("needs reversal"; Financiero has no endpoint) |
| Forgiveness / Exemption (`PropertyTaxSettlementDocumentService`, annul/restore) | `charge` + `settle` / `reverse` | `voucher` / `voucher_reversal` |
| Cash desk receipt (`PaymentReceipt::record()` / reversal) | `charge` + `pay`, using the given `allocation` when present | `external`, with `financiero_receipt_number` as the reference |

- **`treasury:backfill-agreement-ledger [--tenant=]`** charges every existing agreement and replays its
  active payments in consecutive order through the allocator. This gives existing agreements their
  progress. It is idempotent on the source+kind key.

## UI (Private, under Tesorería)

**Pages:**
- **Financiero postings.** `treasury.financiero_postings.index` and `show`.
  - Pattern: `AgreementInstallmentPaymentController` and `agreement-installment-payments/Index.vue`.
  - Filters: status (enum options), operation, source type, date range, taxpayer identification.
  - Each row shows a `StatusBadge`.
  - `Show` lists the attempts, with error and response.
  - **Actions:**
    - Retry: `POST .../retry`, allowed for `failed` or stale postings. It resets the posting to
      `pending`, records `triggered_by`, and dispatches the job. It uses `RetryAction.vue` inside a `Modal` confirm.
    - Mark as booked: `POST .../resolve`, for `manual_required`. It takes an optional Financiero
      reference and sets `resolved_by`.
- **Taxpayer accounts.** `treasury.taxpayer_accounts.index` and `show`: search by identification and
  tax type, the balance (en contra / a favor), the transactions with their lines, and links to the
  source documents.
- **Agreement `Show.vue`.**
  - Add a "Progreso por vigencia y concepto" table (charged / paid / outstanding) built from the ledger.
  - The existing "Contabilidad" badge reads the posting status and gets a retry action.

**Permissions** (`Permission` enum, labels in `lang/es_CO/private.php`, `RoutePermissionMap`):
- `treasury.financiero_postings.view`, `.retry`, `.resolve`.
- `treasury.taxpayer_accounts.view`.
- The Treasurer role gets them automatically. The Auditor role gets the view permissions.

**Navigation:** `PrivateNavigation` entries, plus a `PendingWork` counter for `failed` + `manual_required`.

**Frontend:** use Wayfinder actions, and add TS types under `resources/js/private/types/treasury/`.
Activate the `inertia-vue-development` and `wayfinder-development` skills when building the pages.

## Tests (`Tests\TenantTestCase`, `Http::fake()`)

**Unit:**
- `ImputationAllocatorTest`:
  - order is interest before capital, and the oldest year first;
  - partial payments inside a year;
  - an exact payment;
  - overpayment produces `credit_balance`;
  - rounding cents.
- `TreasuryLedgerTest`:
  - idempotent re-record;
  - reversal negates the lines;
  - the balance sign is correct.

**Feature:**
- **Agreement abonos:**
  - progress per concept after two partial abonos;
  - the reversal writes ledger lines and a reversal posting;
  - the existing `settled_years` and Financiero payload are unchanged (extend the existing
    `FinancieroAgreementPaymentVoucherTest` and agreement payment tests).
- **Electronic payment / ERP Agent:**
  - property tax and ICA write the ledger and the posting;
  - `03`/`04` create `manual_required` postings;
  - re-notifying the same ticket does not duplicate anything.
- **`ProcessFinancieroPosting`:**
  - a 500 response gives `failed` plus an attempt row;
  - a retry gives `posted` plus the reference;
  - a concurrent or second run on a `posted` row is a no-op;
  - the legacy columns are still mirrored.
- **Controllers:**
  - index/show filters;
  - retry/resolve allowed only with the permission and in a valid status (use `withoutRoles()` /
    `withPermissions()`);
  - taxpayer account show.
- **Commands:** the backfill commands are idempotent, and so is the stale sweep.

**Coverage tests to update:** `AuditCoverageTest`, `RoutePermissionCoverageTest`,
`FrontendPermissionNamesTest`, `QueueConfigTest`, `PropertyModelContractTest` (only if new models fall
under PropertyTax).

## Docs

- `docs/treasury-property-tax.md`: add a new "Treasury ledger" section; note the change in "Settled Years".
- `docs/financiero-bridge.md`: the posting log replaces the per-job status description, and add retry/resolve.
- `docs/gaps.md`:
  - §12 becomes PARTIAL (the ledger exists alongside the flags; the calculation is still flag-based);
  - §3 gets a note that electronic payment reversal is now tracked as manual.
- `docs/current-state.md`.

## Commit sequence (atomic, no attribution trailers)

1. `feat(treasury): add taxpayer accounts and treasury transaction ledger schema`
2. `feat(treasury): allocate payments by ET art. 804 imputation order`
3. `feat(treasury): add Financiero posting log with outbox and retry job`
4. `feat(treasury): record agreement charges, abonos and reversals in the ledger`
5. `feat(treasury): record electronic payments, settlements and cash receipts in the ledger`
6. `feat(treasury): backfill agreement ledger and Financiero postings`
7. `feat(treasury): add Financiero postings and taxpayer account screens`
8. `docs(treasury): document the treasury ledger and Financiero posting log`

## Verification

- After each commit, run its tests with `vendor/bin/sail artisan test --compact tests/Private/...`.
  Then run `vendor/bin/sail bin pint --dirty --format agent`.
- At the end:
  - run the treasury-related folders and the coverage tests;
  - offer to run the full suite (`vendor/bin/sail artisan test --compact --parallel`);
  - run `vendor/bin/sail npm run build` for type and compile errors.
- Manual check in the worktree's app:
  1. Create an agreement and record two partial abonos with Financiero unreachable.
  2. Confirm the postings show `failed` with an attempt error, and the progress table shows the concept split.
  3. Restore the token or URL, press Reintentar, and confirm the posting is `posted` with receipt ids.
  4. Run `tenants:run private:sync-permissions` so the new permissions exist locally.

---

# Handoff — status as of 2026-12-04

## Where things stand

- Worktree: `/home/jhdg/ideal10/ams/.claude/worktrees/treasury-transaction-interim-log`, branch
  `feature/treasury-transaction-interim-log`, **pushed to origin** (no PR opened yet). Base: `main` @ `02011816`.
- This file is the approved plan plus this handoff, committed in tree as
  `docs/plans/treasury-transaction-interim-log.md` (the original lived outside the repo).
- Commits (all 8 plan steps landed; steps 1–2 and 4–5 were merged into fewer commits):
  - `b1514ff6` taxpayer account ledger with ET art. 804 imputation
  - `ce5a256f` Financiero posting log with outbox and retries
  - `d08b0d56` agreement charges, abonos and reversals in the ledger
  - `ac97b38e` electronic payments, settlements and cash receipts in the ledger
  - `eef1c4a5` backfill the agreement ledger and the Financiero posting log
  - `90941612` Financiero postings and taxpayer account screens
  - `c8ffcc6e` docs
- Deviations from the plan above (deliberate):
  - Transaction idempotency is `{morph}:{id}:{kind}:{reversed count}`, not unique (source, kind), so a restored settlement or re-pay records again.
  - Posting key is `{morph}:{id}:{operation}:{cycle}`. Manual postings use `...:manual_booking:{purpose}`.
  - The sweep is `treasury:dispatch-stalled-postings`.
  - There is no `next_attempt_at` column; backoff is left to the queue.
  - A `skipped` status was added.
- Verified so far:
  - Targeted suites pass: ledger, posting job, agreements, eCollect, Forgiveness, DocumentLedger, backfills, the new controller tests, the coverage tests (route permissions, frontend permission names, audit) and Navigation.
  - `npm run build` passes.
  - **The full suite has not been run** since commit 2. Ask the user before running it.
- Test environment:
  - Tests run inside the Sail container against DB `testing_ledger`, because the main checkout uses `testing`:
    `docker exec -u sail -e DB_DATABASE=testing_ledger ams-laravel.test-1 bash -lc 'cd /var/www/html/.claude/worktrees/treasury-transaction-interim-log && php artisan test --compact <paths>'`.
  - Never run two test processes at once.
  - `public/build` in the worktree is a git-ignored copy of the main checkout's build.
- Deploy notes:
  - Run `tenants:run private:sync-permissions` (new `treasury.financiero_postings.*` and `treasury.taxpayer_accounts.view` permissions).
  - Run the tenant migrations.
  - Then run `treasury:backfill-financiero-postings` and `treasury:backfill-agreement-ledger`, but **drain the queue first** (see Q1).

## Sonnet QA pass — result

- **Verdict: Financiero-equivalent on normal paths.**
  - Endpoints, payloads and idempotency keys are unchanged; the Financiero client classes are untouched, and in `FinancieroElectronicPaymentVoucher` only the return type changed (now `?array`).
  - Skip conditions are copied from the old jobs.
  - `tries=5` and backoff `[30,120,600,1800]` are kept.
  - Legacy `financiero_*` columns and the `service_data` `financiero_voucher` entries are mirrored identically.
  - `SyncPropertyTaxLiquidation` is untouched.
- The exceptions below are where Financiero could see a difference, mostly a send or a reversal that used to happen and now doesn't.

## Open questions / proposed fixes (awaiting user decision)

The proposal given to the user: fix Q1, Q2, Q4, Q5, Q6 and Q7, each with tests, and choose "isolate" for Q3. **The user has not answered yet.** Confirm before implementing.

1. **Backfill vs. queued old jobs (deploy hazard).**
   - `FinancieroPostingRecorder::queue()` returns without dispatching when a non-SKIPPED posting already exists.
   - If `treasury:backfill-financiero-postings` runs while a legacy `Post*Voucher` job is still queued:
     - an unsynced abono is adopted as EXTERNAL and its voucher is never sent;
     - a pending reversal of a trashed settlement is adopted as POSTED and never sent.
   - Proposed fix:
     - document "drain the queue before the backfill";
     - make the deprecated shims (or `queue()` when called from a shim) dispatch for backfill-adopted EXTERNAL/POSTED rows that have no attempts, e.g. by marking adopted rows (`attempts = 0`, `financiero_reference.adopted = true`) and letting the shim send them.
   - Open: can the backfill tell an abono whose job was lost apart from one that originated in Financiero? Currently it cannot.
2. **Retry then reverse leaves no reversal.**
   - Files: `AgreementPayment::voucherMayHaveReachedFinanciero` and `PropertyTaxSettlementDocumentService::voucherMayHaveReachedFinanciero`.
   - Scenario: staff retry a failed voucher (status becomes PENDING), then the document is reversed or annulled before the job runs. No reversal is queued, and the voucher then skips, so a partial booking from the first attempt stays in Financiero.
   - Old code: sent the reversal whenever `financiero_sync_error` was set.
   - Proposed fix: treat PENDING with `attempts > 0` as "may have reached Financiero".
3. **Ledger failures now block payment flows (decision needed).**
   - Ledger writes run inside the payment transaction in `ElectronicPayment::updateStatus` (eCollect/Wompi notifications) and `PaymentReceipt::record` (Financiero's cash-desk API).
   - Any ledger exception rolls back the payment, so Financiero or eCollect would get an error for money received. Possible causes:
     - `LedgerConcept::from` on an unknown detail type;
     - missing ICA data;
     - a `consecutive` collision in `TreasuryLedger::persist`, whose catch path then calls `firstOrFail` by idempotency key;
     - lock timeouts.
   - Options:
     - (a) catch, log and report (for example a pending-work counter), and let the backfill or a new `treasury:repair-ledger` re-record. This is the recommendation while the ledger runs alongside.
     - (b) accept the coupling.
   - Also review the `persist` catch: `firstOrFail` on a `consecutive` collision is wrong; retry with a new consecutive instead.
4. **Worker crash slows the retry.**
   - `ProcessFinancieroPosting::claim()` returns null for a fresh PROCESSING posting, so the queue's own retry is a no-op. The next send waits up to about 30 minutes for the sweep.
   - Proposed fix: when the claim fails only because the posting is PROCESSING and not yet stale, `$this->release(<seconds until stale>)` instead of returning.
5. **An electronic payment that succeeds again is not re-posted.**
   - Scenario: SUCCEEDED, then not, then SUCCEEDED again. The reversal uses a MANUAL_BOOKING posting, so the voucher cycle never advances, and `queue()` returns the existing VOUCHER without dispatching.
   - Old code: dispatched a new job; Financiero is idempotent on the payment id.
   - Proposed fix:
     - re-dispatch an existing FAILED or PENDING voucher from `updateStatus`;
     - decide whether a POSTED voucher whose manual reversal was RESOLVED should get a new cycle; Financiero's idempotency would answer `already_processed` unless it was reversed there.
6. **Cash-desk allocation is ignored.**
   - `PaymentReceiptController` validates the `allocation` Financiero sends, but `DocumentLedger::recordPayment` re-imputes in ET 804 order. `TreasuryLedger::payAllocated` exists and is unused.
   - The plan said to use the allocation when present. Proposed fix: map the allocation to `LedgerEntry`s and use `payAllocated`.
7. **`ProcessFinancieroPosting::handle` robustness.**
   - `$handlers->for()` throws before the try block and leaves the posting PROCESSING. Move it inside the try.
   - `recordOutcome` runs after the posting is marked POSTED: if it throws, the legacy columns are never written. Write both in one transaction, or catch and log.
   - An exception from `recordOutcome` inside the catch masks the original error.

Minor items (no decision needed; fix if cheap):
- `FinancieroPostingController::resolve` checks `isResolvable()` without a row lock. Lock it, as `retry` does.
- Two concurrent abonos on one agreement read `outstanding()` unlocked and can double-allocate. The same race already exists in `activePaidAmount`. Lock the agreement row in `AgreementPayment::record`.
- `AssessmentLedgerEntries` only absorbs rounding drift below 1 peso per entry; a larger mismatch becomes a spurious `credit_balance`. Log it.
- A legacy document with no voucher posting that is annulled, restored and annulled again gets the reversal key `:reversal:0` twice, so the second reversal is not dispatched. Fixing Q1 (backfill every document) covers this.
- The `service_data` `attempt` value is now the cumulative posting attempts rather than the queue's 1..5. Internal only.
- The postings index has no taxpayer-identification filter (it was in the plan).
- Not reviewed by QA: the Vue pages, PendingWork and docs.

## Next steps for the next session

1. Get the user's answers on Q1–Q7, especially Q3 (a or b) and Q5.
2. Implement the agreed fixes as atomic commits, with tests. Run Pint (`vendor/bin/pint --dirty --format agent` inside the container). Commit with no attribution trailers.
3. Run the affected suites, then ask the user before running the full suite.
4. Push, then open a PR only if the user asks.
