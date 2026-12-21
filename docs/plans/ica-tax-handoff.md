# ICA tax: handoff

Last updated: 2026-12-21 (end of ICA pass 1 of 2). Plan: [ica-tax.md](ica-tax.md) (approved 2026-12-17).

## Where this stopped

Pass 1 did workflows A, D and E (plan section 7). **Next: pass 2, workflows F, G, H and I.** Nothing is left as `wip:`; every commit on this branch is finished work. No test was run locally (the user deferred local test runs); Financiero's CI ran its suite.

| Repo | Branch | Base | Tip after pass 1 |
|---|---|---|---|
| AMS | `feature/ica-tax` | `feature/parties` `496f20cb` | see `git log origin/feature/ica-tax` (pushed with `--force-with-lease` over the plan-only `96c7f08e`, backed up as `backup/ica-tax-pre-restack-2026-12-21`) |
| Financiero | `feature/ica-tax` | `feature/parties` `60e7f800b` | `442a00e64`, pushed; CI "Tests" green (run 50839732718) |

The AMS submodule pin is still `e1eaf6e6e`, as on the branches below (no stack branch bumps it yet). Never base the Financiero companion on the staging squash in Financiero `main`.

## Done in pass 1

**Workflow A (ledger categories).** Already on branch #1 (`c65580d6`: `category`, `concept_code`, `period` on `treasury_transaction_lines`; `ImputationAllocator` orders by category). This branch only adds `LedgerConcept::ICA_SANCTION` (category sanction, after the administrative charge); property tax order is unchanged.

**Workflow D (port, schema, engine).**
- Tenant feature `ica-tax` (`TenantFeature::IcaTax`), off by default. Off is today's behaviour: ICA stays in Financiero, AMS only relays eCollect payments of Financiero liquidations (`EcollectAgentIcaLookupService`, `IcaPayment`), which this branch does not touch.
- One incremental tenant migration, `2026_12_21_130000_create_ica_tax_tables.php` (17 `ica_tax_*` tables); the baseline is untouched. Models, enums, factories and morph aliases under `App\Office\...\IcaTax`.
- Engine `IcaDeclarationEngine` with dated configurable concepts mapped to the fixed form lines 8-40, `LegacyRounding` (activity tax rounded to the thousand only when the year says so, fixing the old branch), sanctions (late filing per month or fraction with the UVT minimum, correction), discounts, daily or percentage interest, staff overrides with reason, and posting components per Financiero concept code. `LegacyIcaDefaults` installs concepts that reproduce Financiero's screen. Unit tests reproduce lines 8-40 (`tests/Office/Unit/IcaTax/IcaDeclarationEngineTest.php`).

**Workflow E (registry, staff filing, slips, posting).**
- Register (RIT): taxpayers are parties. The register form looks the number up (`ica_taxpayers.lookup`: AMS's party, or Financiero's `terceros` when the entity is on `financiero-main-line`) and collects what Financiero's third-party rules require for a new party (document and person type, names or business name, address, DANE department and municipality, e-mail, Financiero regime code). The party is written through `PartyWriter` (`save`, or `ensureInFinanciero` when nothing was typed), so registering needs `financiero-main-line`.
- `IcaFilingService` (draft, update, preview, file, correct, void) and `PaymentSlipService` (numbered slips above imported numbers, installments, daily interest to expiry, payment in ET art. 804 order). Filing charges the ledger and queues the posting in one transaction; a correction charges only the difference.
- Office pages: settings (year, concepts, activities, sanctions, calendar, discounts), taxpayers, dense declaration form with live preview, declaration page with slips. Permissions, route map, navigation group (only with the flag on), audit.
- Posting: `IcaTaxPostingHandler` sends `accrual`, `adjustment`, `void` and `receipt` to Financiero `api/ica-tax-posting.php`; every ICA posting needs `financiero-main-line` (otherwise it is left to staff as a manual booking).
- Financiero companion: `api/ica-tax-posting.php` and `modules/Tesoreria/IndustriaComercio/ContabilizacionIca.php` (type 3 accrual and adjustment, type 2003 reversal, ICA cash receipt with budget lines), idempotent on `posting_key` (`ams_ica_tax_postings`), balanced, closed-period checked. Doc: Financiero `docs/es/industria-comercio-ams.md`.

## Tests

Written or updated, **not run locally** (run them first when resuming, one suite at a time):

```
vendor/bin/sail artisan test --compact tests/Office/Unit/IcaTax tests/Office/Feature/IcaTax \
  tests/Office/Feature/TreasuryLedgerTest.php tests/Office/Unit/ImputationAllocatorTest.php \
  tests/Office/Feature/Audit/AuditCoverageTest.php tests/Office/Feature/Authorization \
  tests/Office/Feature/Navigation tests/Office/Feature/Parties
```

- `IcaDeclarationEngineTest` (unit), `IcaFilingTest` (services, ledger, postings), `IcaTaxpayerRegistrationTest` (party writes and lookup), `IcaStaffFilingControllerTest` (pages end to end), `IcaTaxFlagsOffTest` (flag off: 404s, no navigation, no writes, no Financiero calls).
- Financiero: `tests/Unit/Modules/Tesoreria/IndustriaComercio/IcaTaxPostingEndpointTest.php`, green in CI.
- AMS CI ("Tests", run 50841834443): `migrate --seed` passes with the ICA migration (an earlier run caught two index names over 64 characters, fixed in `fix(ica): name the two ICA indexes…`). It then stops at "Build frontend assets" on Wayfinder `@/routes/site/*` imports that CI does not generate, the same failure as on `feature/parties` and `feature/ideal10-oauth-sso`, so PHPUnit did not run in CI either. No ICA file is among the build errors.

## Judgment calls (no user available; revisit if wrong)

- `ICA_SANCTION` stays on this branch, not branch #1: only ICA uses it.
- Registration requires the Financiero regime as a numeric code typed by staff (AMS has no copy of Financiero's `regimen` catalog) and DANE codes as text (AMS has no DANE catalog).
- Accounting rules in `ContabilizacionIca` are a proposal pending an accountant (plan section 4): two-account concepts book debit/credit by sign; single-account concepts (P11, advances, discounts) pair with concept 04's receivable; rounding goes to `CUENTA_MILES`; the first account of each side is used when a concept has several. Accruals take the next type 3 number; receipts write `tesoreciboscaja` tipo 2 with `id_recaudo` = AMS slip number.
- A void of a posting never booked answers `nothing_to_reverse`; a declaration that books nothing is recorded with type 0.
- Activating a concept stamps `financiero_account_confirmed_at` (staff confirm); an automatic check against Financiero's chart is left for pass 2.
- The ecosystem "Resume here" block lives on branch #1 and was not edited from this branch.

## Next (pass 2)

1. Run the tests above and fix what fails; get both CIs green.
2. **F:** withholding returns, self-withholding, SIMPLE; prefill lines 27, 28, 29 and 32.
3. **G:** `dfu:ica-tax` (preflight, catalogs, registry, declarations, withholdings, payments, ledger; `--verify`).
4. **H:** Counter portal (access requests, registration, guided and official-form filing, signing, slips and payment), plus eCollect and the cash desk reading AMS slips (`EcollectAgentIcaLookupService`, `PaymentNotificationController`, Financiero `app/Treasury/CashReceipt/*`).
5. **I:** documents (declaration, slip with GS1-128, certificates, QR), reports, Financiero ICA screens retired, docs in English and Spanish.
6. Open: accountant approval of the posting rules; whether the ecosystem doc should list branch #8's new tip.

## Working agreements

- One subagent per worktree does the work; the main session supervises. Worktrees live under `.claude/worktrees/<name>`; Financiero's under `/home/jhdg/ideal10/financiero-worktrees/<name>`.
- One test run at a time: all worktrees share one database.
- No AI attribution of any kind in commits or pull requests.
- A change goes in the branch that owns the feature, then branches above are restacked.
- Commit unfinished work as `wip:` with a note here; squash later. Push Financiero before AMS.
- Every AMS feature lands dark behind a tenant feature, with a flags-off test.

**Approved by the plan:** work on all eight stack branches and their Financiero companions; `--force-with-lease` pushes after a backup.

**Needs a separate yes:** merging to `main`, deploying, running the import on real municipal data, deleting branches or backups.

## Reading order

1. This file
2. [ica-tax.md](ica-tax.md)
3. [ica-tax-legacy-spec.md](ica-tax-legacy-spec.md)
4. [ica-tax-research.md](ica-tax-research.md) (snapshot; the plan wins where they differ)

## Deviations from the plan

- The register reuses `parties` through `PartyWriter`; there is no separate taxpayer bridge.
- Rate filters and caps are columns of `ica_tax_concept_rates` (`filters` JSON, `minimum_amount`, `maximum_amount`), not separate `concept_rate_filters`, `concept_caps` and `statutes` tables (statutes are a `statute_reference` text).
- `party_representations`, `registration_requests`, `declaration_signatures`, `withholding_details`, `installments` and `simple_regime_transfers` are not created yet; they come with F and H as further incremental migrations.
