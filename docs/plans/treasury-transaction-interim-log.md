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
- **The Financiero HTTP contracts do not change**, except for electronic payments (2026-12-17):
  `booking_cycle`, the reversal endpoint and `user_document`, see the handoff. The breakdown lives in AMS.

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
   - Added 2026-12-17: `category` (string enum), `concept_code` (nullable), `period` (nullable). See
     the handoff, "Category change".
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
| Electronic payment leaving SUCCEEDED | `reverse` | `voucher_reversal` (decided 2026-12-17; was a manual booking) |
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

# Handoff — status as of 2026-12-17

## Where things stand

- Worktree: `/home/jhdg/ideal10/ams/.claude/worktrees/treasury-transaction-interim-log`, branch
  `feature/treasury-transaction-interim-log`. No PR opened yet.
- **Place in the stack: first** (`ideal10-ecosystem.md`, which now lives on this branch), directly on `main` and below `feature/entity-portals`. Its migrations
  (2026-12-03) reference `private_users`, or `office_users` once entity-portals renamed it (2026-12-06), and
  it can ship alone. Every branch above must be restacked on it.
- **Base: `main` @ `f8156a52`** (2026.12.9), rebased 2026-12-17 from `f53b900e`.
  - One conflict, in the imports of `PaymentNotificationTest`: kept `ProcessFinancieroPosting` (this
    branch) and main's `SyncPropertyTaxLiquidation` and `AuthorizedInvoice`; the now unused
    `PostElectronicPaymentVoucher` import is gone.
  - The `financiero` submodule points at the companion branch, `e1eaf6e6e` (2026-12-17). The companion was rebased
    on Financiero's `main` `092c2da5c`, which moved its classes to `modules/` with Spanish names (the old
    pointer was `828a88480`, on `main` `24751b5ab`; its backup is
    `backup/treasury-transaction-interim-log-pre-rebase-20261217`). Push order: Financiero first, then this branch.
  - Backup of the previous tip `66a723ce`: local branch
    `backup/treasury-transaction-interim-log-pre-restack-20261217`.
  - Pushed (2026-12-17); the remote is level with local.
- This file is the approved plan plus this handoff.
- Commits (all 8 plan steps landed; steps 1–2 and 4–5 were merged into fewer commits):
  - `ebc73d33` taxpayer account ledger with ET art. 804 imputation
  - `fa091488` Financiero posting log with outbox and retries
  - `2ad27113` agreement charges, abonos and reversals in the ledger
  - `1d23c7fa` electronic payments, settlements and cash receipts in the ledger
  - `45538e6c` backfill the agreement ledger and the Financiero posting log
  - `0bbd1604` Financiero postings and taxpayer account screens
  - `6bac7649` docs
  - `0c1b50c1` this plan and handoff
  - `6506c9d5` ledger category, concept code and period
  - `ab0761f2` concept code and period on the taxpayer account screen
- Deviations from the plan above (deliberate):
  - Transaction idempotency is `{morph}:{id}:{kind}:{reversed count}`, not unique (source, kind), so a restored settlement or re-pay records again.
  - Posting key is `{morph}:{id}:{operation}:{cycle}` (`booking_cycle`). Manual postings use `...:manual_booking:{purpose}`.
  - The sweep is `treasury:dispatch-stalled-postings`.
  - There is no `next_attempt_at` column; backoff is left to the queue.
  - A `skipped` status was added.
- Verified 2026-12-17, one process at a time against `testing_ledger`:
  - Rebased tip `0c1b50c1`, before the category change: 404 passed (1910 assertions).
  - `ab0761f2`, same paths: 414 passed (1939 assertions). The 10 new tests are the only difference; no
    existing test was changed.
  - Paths, under `tests/Private/Feature` unless noted: the ledger, backfill, taxpayer account, posting
    and unposted voucher tests; `AgreementControllerTest`, `AgreementPaymentControllerTest`,
    `ForgivenessControllerTest`, `ExemptionControllerTest`, `PropertyRecordSettlementTest`,
    `AuthorizedInvoiceControllerTest`; `Api/Ecollect`, `Api/Financiero`, `Audit`, `Navigation`,
    `Authorization/RoutePermissionCoverageTest`; in `tests/Private/Unit`, `ImputationAllocatorTest`, the
    `Financiero*` voucher, whole-unit and liquidation tests, `ElectronicPaymentServiceTest`,
    `PaymentReconciliationServiceTest`, `FrontendPermissionNamesTest`, `QueueConfigTest`; and
    `tests/Public/Feature/ElectronicPayment*Test`.
  - After the 2026-12-17 fixes, the same paths plus the new tests (`LedgerOutboxTest`,
    `ElectronicPaymentPostingOrderTest`, `TreasuryLedgerMigrationsTest`, `LedgerEntryTest`), all of
    `Api/Financiero`, `AnnulExpiredInvoicesTest`, `PropertyMutationAnnullerTest` and
    `PropertyTaxDocumentGenerationTest`: 486 passed (2256 assertions). Financiero is faked: nothing here ran
    against the real endpoints.
  - The frontend compiles (`vite build`, to a temporary folder). `vue-tsc` reports many older errors,
    none in the posting or taxpayer account files.
  - **The full suite was not run.** It runs only at milestones, on the top of the stack.
  - These runs were on earlier tips (`0c1b50c1`, `ab0761f2`). No tests were run on the tips pushed after the 2026-12-17 rebase: the user chose to push untested; run one full suite per branch before building on them.
- Test environment:
  - Tests run inside the Sail container against DB `testing_ledger`, because the main checkout uses `testing`:
    `docker exec -u sail -e DB_DATABASE=testing_ledger ams-laravel.test-1 bash -lc 'cd /var/www/html/.claude/worktrees/treasury-transaction-interim-log && php artisan test --compact <paths>'`.
  - Never run two test processes at once.
  - Git does not work in this worktree from inside the container, so do not rely on `pint --dirty`
    there: pass Pint the changed files by name.
  - `public/build` in the worktree is a git-ignored copy of the main checkout's build.
- Deploy notes (since 2026-12-20 the branch lands dark, see "Feature flags (2026-12-20)"):
  - Deploying needs no Financiero change: run the tenant migrations and `tenants:run private:sync-permissions`
    (new `treasury.financiero_postings.*` and `treasury.taxpayer_accounts.view` permissions). Every tenant keeps
    today's behaviour; the new tables stay empty.
  - **Databases that already renamed `private_users`** (staging, which deploys `feature/ideal10-oauth-sso`,
    and some local ones) are handled: these migrations reference whichever table exists.
  - Per tenant, later: drain the queue, `tenants:feature financiero-posting-log --tenant=<id> --on`, then
    `treasury:backfill-financiero-postings --tenant=<id>` (see Q1); `tenants:feature treasury-ledger --on`, then
    `treasury:backfill-agreement-ledger --tenant=<id>`. Turn `financiero-main-line` on only once that tenant's
    Financiero runs the `main` line (booking cycle and reversal endpoint).

## Feature flags (2026-12-20)

User requirement of 2026-12-20: every stack branch must merge and deploy to `main` with its features off, behaving as
`main` does today and calling only what Financiero's `master` line already serves. This branch does it with three
`TenantFeature` flags (Pennant, central store, scoped by the string `tenant:<id>`, all off by default); the bridge doc
("Features per tenant") describes them for operators.

- `treasury-ledger` off: `LedgerOutbox::record()` writes nothing and returns null; the taxpayer account routes answer
  404 (`EnsureTenantFeature`), their menu link and pending-work counter are hidden, and the agreement page gets
  `progress: null` (its card is left out).
- `financiero-posting-log` off: `FinancieroPostingRecorder` writes nothing and dispatches the per-document job instead
  (`dispatchLegacyJob`), with `main`'s conditions: an abono's or settlement's reversal only when it had synced or
  failed, and an electronic payment leaving SUCCEEDED is only logged. The three jobs got their `main` body back; when
  the posting log is on they hand off to it (`queueFromLegacyJob`), as before.
- `financiero-main-line` off: `FinancieroApiClient::mainLineFields()` drops `booking_cycle` and `user_document` from
  every payload. With the posting log on, an electronic payment's reversal, or its voucher in a later cycle, becomes a
  `manual_booking` (`needsMainLine`), because Financiero `master` has no reversal endpoint and would answer the second
  voucher as already processed.
- Tests: the branch's ledger and posting tests turn every feature on in `setUp` (`enableTenantFeatures()`);
  `TenantFeaturesOffTest` covers each path with the features off. `main`'s own versions of the 13 changed test files
  were also run against this branch with everything off (see "Verification" in the handoff).
- Known differences with everything off, all deliberate:
  - the stricter Financiero client: a redirect is a failure, and an electronic payment voucher (property tax or ICA)
    must be answered with `ok: true`; an empty 200 no longer counts as booked. Every 200 answer of those two endpoints
    on Financiero `master` carries `ok: true`, so nothing changes against it;
  - the row locks added to abonos and receipts;
  - `EmbedTokenController` filling a missing identification number when Financiero sends one;
  - `treasury:list-unposted-vouchers`' new wording.
- Check of 2026-12-20: `main`'s versions of the 13 changed test files, run against this branch with everything off:
  141 passed, 4 failed, all in `FinancieroElectronicPaymentVoucherTest` and all the stricter confirmation above
  (three fake an empty 200, one expects `post()` to return `true`).

## Category change (2026-12-17)

Lets the ledger hold ICA, whose concepts each municipality configures.

- `treasury_transaction_lines` gains `category`, nullable `concept_code` and nullable `period` (the filing
  period within the fiscal year; null for a yearly amount).
- `LedgerCategory`: `sanction`, `interest`, `tax`, `credit`. `LedgerConcept::category()` maps every
  concept; `administrative_charge` is a sanction. `TreasuryLedger` writes the category itself, so a caller
  cannot set a wrong one.
- `ImputationAllocator` orders by fiscal year, then category, then the concept's fixed order, then period,
  then concept code. Property tax sets neither code nor period, so its split is unchanged.
- `LedgerEntry::key()` and `TreasuryLedger::outstanding()` keep different codes and periods apart, and
  reversals copy both.
- **The branch's own create migration was edited** instead of adding one. The rule against editing
  protects databases that already ran a migration. None ran this one: it is on no other branch or tag, the
  branch has only had `Tests` runs in CI (never `Deploy`), and no local database has the table. The test
  database is rebuilt from the migrations.
- `AgreementLedger::progress()` still groups by year and concept only, since agreements are property tax.
- For the ICA branch to settle: `LedgerConcept` has no ICA sanction case yet, so ICA sanctions need one
  (category `sanction`). Within a year all interest is paid before any tax, across periods; confirm that is
  the wanted reading of art. 804 for taxes filed by period.

## Sonnet QA pass — result

- **Verdict: Financiero-equivalent on normal paths.**
  - Endpoints, payloads and idempotency keys are unchanged; the Financiero client classes are untouched, and in `FinancieroElectronicPaymentVoucher` only the return type changed (now `?array`).
  - Skip conditions are copied from the old jobs.
  - `tries=5` and backoff `[30,120,600,1800]` are kept.
  - Legacy `financiero_*` columns and the `service_data` `financiero_voucher` entries are mirrored identically.
  - `SyncPropertyTaxLiquidation` is untouched.
- The exceptions below are where Financiero could see a difference, mostly a send or a reversal that used to happen and now doesn't.

## Decisions and fixes (2026-12-17)

The user decided: isolate ledger failures for both taxes (Q3), replace the manual reversal tasks with
automatic management (Q5), and fix Q1, Q2, Q4, Q6, Q7 and the cheap minor items. All are done on the AMS
side, with tests:

| Item | What was done | Where |
|---|---|---|
| Q1 | The old job shims send what the backfill adopted (a posting with no attempt rows); "drain the queue" is documented. Still open: the backfill cannot tell a lost job from an abono made in Financiero | `FinancieroPostingRecorder::queueFromLegacyJob()` |
| Q2 | A retry that has not started counts as sent | `FinancieroPosting::mayHaveReachedFinanciero()`, `FinancieroPostingRecorder::withdraw()` |
| Q3 | Every flow saves a `LedgerEvent` in its transaction; the ledger is written after the commit, and `treasury:repair-ledger` (every 15 min) records what was missed. Counted in `PendingWork`. A posting goes out without its transaction and is linked later | `LedgerOutbox` |
| Q3, `persist` | A taken `consecutive` is retried with a new number, up to 5 times | `TreasuryLedger::persist()` |
| Q4 | The job is released until the posting is stale | `ProcessFinancieroPosting::claim()` |
| Q5 | Automatic reversal and rebooking by cycle, in order | `FinancieroPostingOrder`, `ElectronicPaymentVoucherHandler` |
| Q6 | The receipt's `allocation` is what the ledger charges and pays | `DocumentLedger::recordPayment()` |
| Q7 | Handler lookup is inside the try; a failed mirror is logged and changes nothing | `ProcessFinancieroPosting` |
| Minor | `resolve` locks the row; abonos and their reversals lock the agreement; totals far from their assessments are logged; reversal keys no longer repeat on legacy documents; identification filter on the postings list | |
| Migrations | All three 2026_12_03 migrations reference `office_users` when it exists, else `private_users` | |
| Concepts | `concept_code` has a binary collation; `LedgerEntry` refuses a period outside 1-12 | |

**HTTP contract shared with Financiero** (its side is built separately; deploy it first):

- `POST api/electronic-payment-voucher.php` and `POST api/ica-electronic-payment-voucher.php` take an
  optional integer `booking_cycle` (default 0). Active booking: already processed. Latest booking reversed:
  book again only if `booking_cycle` is greater than its cycle, else book nothing and answer
  `{ok:true, already_reversed:true}`.
- `POST api/electronic-payment-voucher-reversal.php` `{electronic_payment_id, booking_cycle}` covers both
  kinds: `{ok:true, reversed:true}`, `{ok:true, nothing_to_reverse:true}` or
  `{ok:true, already_reversed:true}`. Reversing cycle N never touches a higher cycle. Added after the
  review: optional `user_document` (only on a staff retry), and 422 when the voucher's period is closed.

Things to know:

- A reversal whose voucher did not end `posted` waits 15 minutes from the voucher's last attempt, because a
  call AMS timed out on may still book. This also applies to abonos and settlements.
- A `failed` reversal holds the next voucher back until staff retry it.
- An already withdrawn payment found by the backfill gets a `failed` reversal, not an automatic one: staff
  may have undone it by hand before.
- ERP Agent `03`/`04` payments keep the manual booking; nothing is automatic if they are undone.
- The `financiero_postings` create migration gained `booking_cycle` (same reasoning as "Category change").

## Review fixes (2026-12-17)

All six findings were confirmed in the code and fixed, each with a test that covers it.

| Finding | What was done | Where |
|---|---|---|
| A reversal sent to a Financiero without the endpoint ended `posted` (302 to the home page, then a 200 page) | POST calls do not follow redirects; electronic payment vouchers need `ok: true`, reversals also an outcome | `FinancieroApiClient::post()`, `FinancieroElectronicPaymentVoucher::confirmed()` |
| A closed period did not stop a reversal | Financiero checks it: for `user_document` when sent, else for any active user with a lock date. AMS sends the retrying user's `identification_number` | Financiero `Modules\Contabilidad\Comprobante\WriteGuard::forAnyUser()`, `Modules\Contabilidad\PeriodoCerrado::isOpenForAnyone()` (before the 2026-12-17 rebase on `main` `092c2da5c`: `App\Accounting\Voucher\WriteGuard`, `App\Accounting\ClosedPeriod`); AMS `ElectronicPaymentVoucherHandler` |
| The backfill invented a cycle for documents withdrawn after the deploy | Skips documents with a voucher or reversal posting | `BackfillFinancieroPostings::once()` |
| The voucher of a payment whose invoice was annulled was skipped silently | Loads annulled documents; fails if the row is gone | `ElectronicPayment::settledPayable()` |
| `treasury_ledger_events` was not checked by the migrations test | Added | `TreasuryLedgerMigrationsTest` |
| Financiero's endpoint tests never ran in CI | MariaDB 10.11 service, non-strict as production | Financiero `.github/workflows/tests.yml` |

- Financiero commits, on its branch `feature/treasury-transaction-interim-log`, rebased on `main` `092c2da5c`
  (2026-12-17; before: `f661c286c`..`828a88480` on `24751b5ab`). The five commits are `94b862117` (booking
  cycles), `53b81ad4c` (reversal), `d1a7417c0` (docs), `7b2ff224e` (CI) and `e1eaf6e6e` (closed period; the tip).
  The endpoint code is now `modules/Tesoreria/PagoElectronico/` (`ContabilizacionRegistry`,
  `PagoElectronicoReversal`, `ReversalRefused`), the tests `tests/Unit/Modules/Tesoreria/PagoElectronico/`; the
  endpoints in `api/` keep their paths. The old hashes are `9b89e55d2` (CI) and `828a88480` (closed period).
  The results below are from before the rebase. Its full suite passed against a throwaway MariaDB 10.11 (2759 tests, 4
  skipped). The workflow itself has not run on GitHub.
- AMS (before the final rebase; not re-run on the pushed tips): the paths listed under "Verified" passed again, one process at a time (471 passed, then 70
  passed, two test classes repeated). AMS and the real endpoints have still not been tried together.
- A staff member with no open period in Financiero cannot retry a reversal, even one that only failed on the
  network: Financiero checks whoever it is told about, as it does for abonos.
- Abonos and settlements also needed `user_document`; done afterwards, see the next section.

## Staff document and Financiero comparison (2026-12-17)

**`user_document` on abonos and settlements.** `FinancieroPostingUser` chooses it and the handlers send it on
all six endpoints: the retrying user's `identification_number`, else that of whoever made the change.

- No column was added: `treasury_ledger_events` already records who created, restored, reversed or annulled a
  document (`created_by`) and which posting it belongs to (`posting_id`).
- Jobs queued before the posting log have no event: their vouchers use the creator on the document, and their
  reversals the audit trail (`activity_log`).
- If nobody has a document, the posting ends `failed` without calling Financiero, with a Spanish message. The
  queue still makes its 5 tries, so completing the document in that time is enough.
- No AMS screen edits a staff user's document, so `EmbedTokenController` now fills a missing one from what
  Financiero sends at each embed login. It never replaces one.
- An abono or agreement undone through the bridge names no staff user. If AMS booked the abono, its reversal
  fails until staff retry it.

**Everything AMS calls on Financiero, `c60a9b17` against `828a88480`** (read and compared, not run; Financiero's `main` has since moved to `092c2da5c` and the companion to `e1eaf6e6e`, and this comparison was not repeated). All 18
endpoints exist and keep their paths, token check and answers. Differences that matter:

| What | Effect on AMS |
|---|---|
| `user_document` required on abonos, settlements and their reversals; their dates must be open for that user | handled above; a closed period leaves the posting `failed` |
| Reversals are refused if the voucher has lines in a closed bank reconciliation | posting `failed`; reopen it in Financiero and retry |
| `property-tax-agreement-installments` no longer leaves out agreements whose installments do not add up | more agreements can be paid through eCollect `04`; no change needed |
| `other-collections-pending` and `electronic-payment-voucher-reversal` did not exist at the old pointer | AMS already calls both, so they start to work |
| Financiero needs PHP 8.5, and its image serves with FrankenPHP | the compose files build it from the submodule; no AMS change |
| **Opposite direction:** `AMS_API_PATH` and the embed login moved from `/private` to `/office` (`b827e8840`, on Financiero's `main`) | **incompatible with this branch**, which serves `/private`. `feature/entity-portals` fixes it. See "Open questions" in `ideal10-ecosystem.md` |

**Found, not new and not fixed:** Financiero keys a settlement voucher by its consecutive only. After an
annulment its registry row stays, so booking the restored document answers `already_processed` with the old,
annulled voucher and AMS marks it `posted`: nothing is booked. The old pointer does the same. It needs booking
cycles on those endpoints, as electronic payments have.

Tests, one process at a time against `testing_ledger`: the paths under "Verified" plus the new
`FinancieroPostingUserTest`, 483 passed (2286 assertions); `AnnulExpiredInvoicesTest`,
`PropertyMutationAnnullerTest` and `PropertyTaxDocumentGenerationTest`, 26 passed (65 assertions). Financiero is
faked in all of them. The full suite was not run.

## Original questions (kept for context; all settled above)

**Rechecked against `main` @ `f8156a52` (2026-12-17), before the fixes.** None was fixed by main. What its newer commits change:

- **Q3 covers more traffic.** eCollect can now find and pay authorized invoices (`890580f2`), and while
  agreements are kept in Financiero its abono screen settles years through `authorized-invoices` and
  `payment-receipts` (`2667c4d7`, `20144b7d`). Creating an authorized invoice writes no ledger entry; paying
  one does (the eCollect notification or the cash-desk receipt), so it was there that a ledger failure
  would have rejected the payment.
- **Q5 now also applies to authorized invoices** paid through eCollect, for the same reason.
- **Q6 can differ by a peso or two per concept.** Since `f8156a52` the whole-peso components AMS sends
  Financiero add up to the total, with interest absorbing the rounding. `AssessmentLedgerEntries` instead
  puts the rounding on the last entry. Using the `allocation` (or the same rule) would make both agree.
  Receipts of authorized invoices can now also be reversed by invoice consecutive.
- **Q1, Q2, Q4 and Q7:** no change; main did not touch the code they are about.
- The QA verdict above that payloads are unchanged still holds relative to `main`: the rebase keeps main's
  new rounding, and this branch adds only the return value.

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

1. Done 2026-12-17: this branch, Financiero's companion (now `e1eaf6e6e`, rebased on `main` `092c2da5c`; it was `828a88480`) and the backups. The earlier pushes carried the old hashes; push the rebased Financiero first, then this branch. Work is paused at the user's
   request; see `ideal10-ecosystem.md`, "Resume here".
2. `feature/entity-portals` is restacked on it and pushed (ledger files in `Office`, morph aliases, the `*_type`
   columns and the morph-name prefixes of `stream` and both `idempotency_key` columns in the alias conversion). Do
   not restack it again unless this branch changes.
3. Decide how this branch is released before entity-portals, given that the pinned Financiero calls `/office`
   (`ideal10-ecosystem.md`, "Open questions").
4. Decide whether to give settlement vouchers booking cycles in Financiero, so a restored document is booked again.
5. Try both ends together against a staging Financiero: book, reverse, book again, for property tax and ICA; an
   abono and a settlement with their users; and a closed period.
6. The full suite runs only at milestones, on the top of the stack. Open a PR only if the user asks.
