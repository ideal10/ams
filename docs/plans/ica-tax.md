# ICA tax: full migration into AMS, with public filing

Status: approved 2026-12-17 and implemented; what was built and what is left is in [ica-tax-handoff.md](ica-tax-handoff.md). The plan is kept as approved: its branch numbers are those of that date, and the current order is in `docs/plans/ideal10-ecosystem.md`.

## Context

ICA (Industria y Comercio) still lives in Financiero (`tesoindustria*`, `teso-industria.php` and about 65 related files). Clerks type the interest, discounts, sanction amounts, withholdings and advances. There is no filing calendar, corrections don't link to the original, and nothing detects non-filers. AMS only relays eCollect payments for ICA.

`feature/ica-tax` (33 commits, about 6,300 lines) is a useful start: catalogs, calculators, staff pages and importers. It has no portal, payments, PDFs, withholding returns or cutover. It also edits the baseline tenant migration, which the project rules forbid.

**Outcome:** AMS owns ICA from registration to payment, with a configurable calculation engine, staff screens and full public self-service. Financiero keeps accounting and cash desk. Its ICA screens are retired.

## Decisions made

| Topic | Decision |
|---|---|
| Ownership | AMS owns ICA; Financiero's screens are cut over |
| Accounting | Financiero books; AMS triggers automatically on filing, correction, void and payment |
| People | AMS-wide `parties`; property tax moves onto it, keeping each year's name and ID on `property_owners` |
| `terceros` | Primary for shared fields; `parties` is the replica. AMS-only fields are written after the `terceros` write |
| Cadastral owners | Linked if already in `terceros`; property tax never creates rows there |
| Financiero unreachable | Party writes are blocked with a clear error; reads keep working |
| Replica refresh | Scheduled fingerprint comparison, plus refresh on use |
| Balances | Ledger branch joins the stack and is the source of truth for ICA |
| Engine | Configurable concepts mapped to a fixed national form |
| Filings | Annual, ReteICA, periodic self-withholding, SIMPLE regime |
| Corrections | Linked, locked versions; only the difference is charged |
| Interest and discounts | Filing calendar, daily interest, dated discounts; recorded staff overrides |
| Sanctions | Dated configurable rules, applied automatically; recorded staff overrides |
| Payment | Numbered slips; installments and optional partial payments |
| Registration | Online requests, approved by staff |
| Portal access | Code to a registered contact, or staff approval |
| Signature | Per municipality: one-time code or signed paper upload |
| Filing UI | Staff: one dense page. Taxpayers choose guided steps or the official form |
| Enforcement | Detection and reports only |
| Import | Full history, amounts exactly as charged |
| Imported debt | Frozen by default; a municipality may enable live interest after a preview |
| Go-live | All municipalities at once; the portal opens only when filing, signing and paying all work |
| Branches | `parties`, then one ICA branch |
| Styling / PDFs | Convert all of Counter to Tailwind first; PDF branch joins the stack |

## 1. Stack order

| # | Branch | Work needed |
|---|---|---|
| 1 | `feature/treasury-transaction-interim-log` | Rebase on `main` (one test conflict); add the ledger change below |
| 2 | `feature/entity-portals` | Restack; move ledger files to `Office`; register their morph aliases and add their `*_type` columns to the alias conversion |
| 3 | `feature/tenant-settings` | Restack |
| 4 | `feature/pdf-document-restyle` | Add; resolve 7 shared Blade files; `DocumentIssuer` reads `EntitySetting`, not `tenant()` |
| 5 | `feature/ideal10-site-merge` | Restack; **finish the Counter half of Phase 6** before ICA portal pages start |
| 6 | `feature/ideal10-oauth-sso` | Restack (plan only) |
| 7 | `feature/parties` | New |
| 8 | `feature/ica-tax` | Rebuilt here |

**Why the ledger goes first:** its migrations (2026-12-03) reference `private_users`, which entity-portals renames on 2026-12-06. It can also ship alone.

**Ledger change, before it lands:** `treasury_transaction_lines` gains `category` (sanction, interest, tax, credit), nullable `concept_code` and nullable `period`. `LedgerConcept` maps to a category, and `ImputationAllocator` orders by category. Property tax results must not change.

**Stack ownership**
- This session owns all eight branches and their Financiero companions, and may commit to any of them.
- A change goes in the branch that owns the feature, not as a patch in ICA. Examples: ledger categories in #1, morph aliases in #2, entity settings in #3, PDF kit fixes in #4, Counter styling and account routes in #5. Branches above are then restacked.
- Back up every branch before rewriting it, including the current `feature/ica-tax`.
- **Approving this plan also approves** `--force-with-lease` pushes to these stack branches, after a backup and passing affected tests. If the remote has commits we don't have, stop and ask.
- **Still needs a separate yes:** merging to `main`, deploying, running the import on real municipal data, deleting branches or backups.

**Working rules**
- Create worktrees under `.claude/worktrees/`. Subagents do the work in each one; the main session supervises.
- Update `docs/plans/ideal10-ecosystem.md` with the new order; it moves to the new first branch.
- Create matching `feature/parties` and `feature/ica-tax` branches in Financiero.
- No AI attribution in commits or pull requests.

## 2. `feature/parties`

- **`parties`:** identification type and number (unique number, as `terceros.cedulanit`), natural or legal person, names, contact data, DANE codes, tax regime, `financiero_linked_at`, `financiero_fingerprint`, `financiero_synced_at`, plus AMS-only fields.
- **Links:** nullable `party_id` on `property_owners` and `taxpayer_accounts`.
- **`PartyWriter`** is the only writer:
  - It writes `terceros`, reads the result back, updates the replica, then saves AMS-only fields.
  - Property tax uses a local-only path that never calls Financiero.
  - A local party is created in `terceros` when ICA first needs it.
- **`PartySynchronizer`:** the scheduled comparison and the on-use refresh.
- **Backfill `parties:backfill-property-owners`:** links by normalized ID. Placeholder IDs, ID type conflicts and very different names stay unlinked and go to a review screen.
- **Property tax readers (about 80 backend files):** documents and bridge responses keep the yearly copy. Search, contact data and account lookup move to the party. Cadastral imports and property mutations link parties as they write owners.
- **Financiero:** add create/update and paged-fingerprint endpoints beside `api/terceros.php` and `api/terceros-search.php`.

## 3. `feature/ica-tax`: port from the old branch

- **Keep and move to `App\Office`:** models, catalogs, calculator structure, `LegacyRounding`, permissions, navigation, audit and tests.
- **Replace:** `FinancieroTaxpayer` (by parties), fixed component classes, fixed-column totals and the single create form.
- **Drop:** the unrelated property tax `RateSettingType` to `ConceptType` rename, and all baseline migration edits. Every table gets a new incremental tenant migration.
- **Fix:** `ActivityDetailCalculator` always rounds to thousands; legacy does so only when `actreondeoica='S'`.

### Data model (`ica_tax_*`)

| Area | Tables |
|---|---|
| Registry | `taxpayers` (party, regime, withholding and self-withholding flags, status), `taxpayer_representatives`, `establishments`, `establishment_activities` (all dated), `registration_requests` with attachments |
| Rules | `economic_activities` with dated rates, `concepts`, `concept_rates`, `concept_rate_filters`, `concept_caps`, `statutes`, `due_dates`, `discounts`, `sanction_rules` |
| Filings | `declarations`, `declaration_lines`, taxable base, activities, sanctions, `withholding_details`, `declaration_signatures` |
| Payment | `payment_slips`, `installments`, `simple_regime_transfers` |
| Portal | `party_representations` (Counter user, party, role, status), access codes |

- **`declarations`:** form type, fiscal year, period, consecutive, version, `replaces_id`, status, due date, interest mode, and a snapshot of the rules used.
- **Statuses:** draft, awaiting signature, filed, superseded, voided.
- **Uniqueness:** one version in force per taxpayer, form, year and period.

### Calculation engine

Follow the property tax pattern: enum, callable, cast, then UI option.

- **Concept:** form line, base (taxable income, activity tax, ICA tax, financial units, fixed), dated rate and divisor, filters, minimum, caps, rounding, discount and interest flags, and Financiero code.
- **Filters:** activity, taxpayer type, regime, establishment count, has signs, income range.
- **Order:** income → taxable base → activities → minimum → surcharges → credits → advances → sanctions → balance → discount → interest → total.
- **Activation:** Financiero must confirm the concept has an account first.
- **Defaults:** seeded to reproduce legacy lines 8-40. Legacy quirks become settings, such as applying the minimum with zero income.
- **Reuse:** `InterestRate`, `FiscalUnit` (UVT), `MoneyFactory`, and the arithmetic in `LateInterestCalculator`.
- **Explanations:** every line stores its inputs and rule, for the taxpayer's "how was this calculated" and the staff inspector.

### Filing and payment

- `IcaFilingService` is shared by Office and Counter: draft, validate, sign, file, correct, void.
- Filing locks the document, charges the ledger and queues the posting in one transaction.
- Lines 27, 28, 29 and 32 are prefilled from withholdings, self-withholdings, the prior advance and the credit balance. Edited values are flagged for staff.
- Slips recalculate interest to their expiry date. Payment goes through `TreasuryLedger` in art. 804 order.
- **Slip numbers** start above the highest imported `id_industria`, because slips and old barcodes share service code `02`. An old barcode resolves to the imported declaration's next installment.
- `EcollectAgentIcaLookupService` and `PaymentNotificationController` read AMS slips. The portal checkout (eCollect/Wompi) accepts slips as well as properties.

### Office

- Declarations, dense entry page, registration and access request queues, withholding returns, slips, calendar and rule settings.
- Taxpayer page: registry, filings, balance, documents.
- Reports: non-filers, late payers, balance by age, declared income against withholdings, income by activity, exógena 1481.

### Counter

- **Accounts:** email verification, password reset and profile, all missing today.
- **Access:** request a NIT, code or document review, then switch between taxpayers.
- **Features:** registration, guided or official-form filing with autosave, signing, corrections, withholding returns, slips and payment, history, certificates.
- **Public:** QR document verification showing minimal data, and slip payment by number.
- **Security:**
  - A policy on every taxpayer route; throttled lookups and codes.
  - Hashed, expiring, single-use codes; private storage for uploads.
  - Income data is never shown anonymously.
- Gate with a new Pennant feature per entity, off until launch.

### Documents

Declaration in the national form layout, payment slip (GS1-128 through `PropertyTaxBarcodeService::fromCodes()`), withholding certificate, and registration and cancellation certificates. All use the shared PDF kit and carry a verification QR.

## 4. Financiero changes

- **Posting endpoint:** accrual, adjustment, void and receipt, with amounts per concept code. It is idempotent, must balance, and rejects closed periods. Start from `ContabilidadIcaShared.php`, not the clerk screens.
- **Don't carry over:** the `P13B` typo, the `P12` sign flip, unposted lines 22/24/26/28/32, the uncapped rounding adjustment, or the 401 voucher type mismatch. Each changes entries, so an accountant must approve worked examples first.
- **Cash desk:** `app/Treasury/CashReceipt/*` finds ICA slips through AMS and reports receipts and annulments back.
- **AMS bridge API:** `/office/api/financiero/ica-tax`, with new abilities `ica-tax:read` and `ica-tax:write`.
- **Screens:** add ICA to the hosted `/ams-treasury` module; retire old pages with `RetiredScreen::blockPage()`.
- **Remaining readers:** switch reports, comparisons and bulk re-posting tools to AMS, or retire them.
- **Freeze flag:** makes ICA read-only during the migration window.

## 5. Migration: `dfu:ica-tax`

Replaces the branch's three `treasury:*` commands.

```
dfu:ica-tax {--tenant=*} {--all} {--only=*} {--dry-run} {--verify} {--report=}
  {--source-db=} {--source-db-prefix=} {--source-host=} {--source-port=} {--source-user=} {--source-password=}
```

| Section | Source | Notes |
|---|---|---|
| `preflight` | all | Duplicate or undated concepts, `P13`/`P13B`, unknown states, missing people. Writes nothing |
| `catalogs` | `codigosciiu`, `tesoingresos_ica_det`, `tesosanciones`, `tesoparametros` | Parenthesize the `codigo='04'` condition |
| `registry` | `tesorepresentantelegal`, `tesoestablecimiento*` and related | Handles both key schemes. Activities without an establishment go to the main one and are flagged |
| `declarations` | `tesoindustria`, `_det`, `_gra`, `_ciiu`, `_san` | Keeps numbers. `S` open, `P` paid, `N`/`R` voided, `H` historical; 401 rows become voids |
| `withholdings` | `tesoindustriaretenciones_cab`, `_det` | Base and rate stay unknown |
| `payments` | active ICA rows in `tesoreciboscaja` | Rebuilds installments; ignores `pagos` |
| `ledger` | imported rows | Opening charges and payments marked `external`; never posted again |

- **Behaviour:** source is read-only. Safe to re-run by legacy ID. Uses a lock, a run ID, `dfu_migration_log` and exit codes 0/1/2, like `migrate:dfu`.
- **Corrections** are linked only when the typed number matches a declaration of the same taxpayer and year; the rest go to review.
- **`--verify`** compares counts and totals by year, state and component, plus open balances and receipts. Any unexplained difference fails.

### Go-live, all municipalities together

1. Run `preflight` everywhere and fix or record each finding.
2. Rehearse the full import on copies of every database; time it and verify it.
3. **Go/no-go:** every municipality verifies cleanly and has approved its rules, calendar, accounts and signature method. One failure delays everyone.
4. Window: back up, freeze, import, verify, switch eCollect and the cash desk, retire the old screens.
5. Smoke-test each municipality, then open the portal.
6. **Rollback:** before the first AMS filing or payment, unfreeze Financiero and discard the import. After that, fix forward.

## 6. Build order in the ICA branch

1. Port, schema, rules settings, engine
2. Registry and staff filing
3. Ledger, slips, eCollect, Financiero posting
4. Withholding, self-withholding, SIMPLE
5. `dfu:ica-tax`
6. Portal access, registration, filing, signing, payment
7. Documents, reports, Financiero screens
8. Docs in English and Spanish: new `docs/treasury-ica-tax.md`; update the bridge, tenancy, architecture and gaps docs

The migration comes before the portal so real data can test the engine.

## 7. Execution: dynamic workflows with mixed models

Run one workflow per step, not one giant run. The main session reads each result, then writes the next workflow from what was found. Load the `workflow-authoring` skill before the first one.

| Model | Used for |
|---|---|
| Opus | Rebase conflicts with logic in them, ledger, engine, party writes, filing transaction, accounting, import mapping, security; all final reviews |
| Sonnet | CRUD, settings screens, Vue pages, Tailwind conversion, PDFs, endpoints, tests, docs |
| Haiku | Inventories, mechanical renames and namespace moves, translation keys, running tests and summarizing failures |

**Shape of each workflow**
1. **Scout:** list the exact files and existing patterns.
2. **Build:** one writer per worktree at a time. Run in parallel only across separate worktrees or for read-only work.
3. **Test:** a single agent runs the affected tests, because all worktrees share one database.
4. **Review:** an Opus agent that didn't write the code checks it against this plan and the Financiero source.
5. **Fix and commit:** small commits in the owning branch, then restack.

Keep each workflow under five agents, the session's size guideline, unless you ask for more.

**Workflow sequence**

| # | Workflow | Done when |
|---|---|---|
| 0 | Restack branches 1-6 with the PDF branch added; publish plans and handoffs | Affected tests pass on each branch; a fresh clone has everything needed to continue |
| A | Ledger category change, then restack | Property tax ledger tests pass unchanged |
| B | Counter to Tailwind, in site-merge | Visual suite passes for Counter |
| C | Parties and its Financiero endpoints | Property tax output is unchanged |
| D | ICA port, schema, engine | Legacy lines 8-40 reproduced in tests |
| E | Registry, staff filing, slips, posting | A staff filing is paid and posted in test |
| F | Withholding, self-withholding, SIMPLE | Prefill of lines 27 and 28 works |
| G | `dfu:ica-tax` | Fixtures verify cleanly, including re-runs |
| H | Portal | Full browser journey passes, plus a security review |
| I | Documents, reports, Financiero screens, docs | End-to-end verification passes |

A failed "done when" stops the sequence. Design questions this plan doesn't answer come back to you instead of being decided by an agent.

### Resuming from another computer

Git is the only thing that travels. Today every stack branch matches its remote, but this plan, the session memory and 10 `backup/*` branches exist only on this computer.

**Workflow 0, before any code: publish the plan**
1. Push the current `feature/ica-tax` as `archive/ica-tax-original`, so the original work stays available.
2. Restack so the documents have their final home (the branch order in section 1), then commit:

| File | Branch | Content |
|---|---|---|
| `docs/plans/ideal10-ecosystem.md` | #1 ledger, inherited by all | New order, ownership rules, decisions log, and a **"Resume here"** block at the top |
| `docs/plans/treasury-transaction-interim-log.md` | #1 | Place in the stack, and the category change |
| `entity-portals.md`, `tenant-settings.md`, `ideal10-site-merge.md` and their handoffs | #2, #3, #5 | New base, what this plan adds to them, current status |
| `docs/plans/pdf-document-restyle.md` (new) | #4 | Purpose, overlap with tenant-settings, status |
| `docs/plans/ideal10-oauth-sso.md` | #6 | New base |
| `docs/plans/parties.md` and `parties-handoff.md` (new) | #7 | Section 2, decisions, status |
| `docs/plans/ica-tax.md` and `ica-tax-handoff.md` (new) | #8 | This full plan, the legacy ICA spec with file and line references, status |
| `docs/ica-tax-implementation-plan.md` | #8 | Marked superseded, linking to the new plan |

3. Commit the working agreements too, since memory stays local: subagents per worktree, models per task, one test run at a time, no AI attribution, approved and unapproved actions.
4. Push branches #7 and #8 immediately as plan-only branches, as oauth-sso is today.

**If the restack takes more than one session,** first push this plan to `feature/ica-tax` on its current base, so it is never only local.

**"Resume here" block:** current workflow and step, next action, branch tips, anything blocked, and the order to read the documents in.

**Each handoff records:** what is done, what is next, commit IDs, test commands with their last results, open questions, deviations from the plan, and the Financiero companion branch and commit.

**After every workflow, and before stopping mid-way:**
- Commit finished work; commit unfinished work as `wip:` with a note in the handoff, and squash it later.
- Update the handoff and the "Resume here" block, then push AMS and Financiero, Financiero first so submodule pointers resolve.
- Push each new backup as `backup/<branch>-pre-restack-<date>`.
- Never leave needed state only in a worktree, a workflow script or memory.

**Setting up the other computer** (written into the ecosystem doc): clone with submodules, fetch, create the needed worktrees, give each its own `.env`, `vendor` and `node_modules`, start Sail, and run the listed tests. `.env` files and database copies are never committed; the doc lists which values are needed and where to get them, without the values.

**One computer at a time:** the stack gets rewritten, so a second session starts only after the first has pushed. It resets nothing: it fetches, compares with the tips in "Resume here", and stops if they differ.

**Also on this computer:** save memories for stack ownership, workflow preferences and the handoff rule.

## 8. Confirm before go-live

I have not verified these; they need the municipality, an accountant or legal counsel:

- Sanction rates, minimums and reductions, and the interest rule, under each municipal statute
- The national form version in force, and who must sign it
- Legal acceptance of one-time code signatures
- SIMPLE regime rules, and the format of DIAN's transfer information
- Real data volumes and quality. The local databases were stopped, so nothing here was checked against data

## Verification

- **Engine:** unit tests for each line, filter, sanction and interest rule. Recalculate imported automatic declarations and compare with the stored lines; explain every difference.
- **Ledger change:** existing property tax ledger tests pass unchanged.
- **Parties:** property tax invoices, PDFs and bridge responses are identical before and after the backfill.
- **Feature tests (`TenantTestCase`):** filing, correction of a paid declaration, void, slips, partial payment, old barcodes, access policies, outage blocking, and expired or reused codes.
- **Coverage tests:** `RoutePermissionCoverageTest`, `AuditCoverageTest`, `FrontendPermissionNamesTest`.
- **`dfu:ica-tax`:** fixtures for every state, both registry schemes, dry run, re-run and failed verification.
- **Financiero:** posting tests for balanced entries, idempotency and closed periods, plus an HTTP run against a restored tenant copy.
- **End to end in a browser:** register, approve, file in both layouts, sign, pay, see the receipt in Financiero, correct, and download certificates.
- Run affected tests with `vendor/bin/sail artisan test --compact`, then Pint. Never run two test suites at once, because they share a database.
