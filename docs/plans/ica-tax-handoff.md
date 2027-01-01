# ICA tax: handoff

Last updated: 2027-01-01 (ICA pass 2 of 2 ended on 2026-12-21). Plan: [ica-tax.md](ica-tax.md) (approved 2026-12-17). Reference doc: [../treasury-ica-tax.md](../treasury-ica-tax.md) (Spanish: [../es/tesoreria-industria-comercio.md](../es/tesoreria-industria-comercio.md)).

## Where this stopped

Passes 1 and 2 did workflows A, D, E, F, G, H and I of plan section 7. Everything is committed as finished work, with no `wip:` commits. No test was run locally in either pass; the suites were run and fixed afterwards (results in [stack-handoff.md](stack-handoff.md), "Tests"). Pass 2 did not touch Financiero.

The branch sits on `feature/parties` and below `feature/document-management`. Current tips, in AMS and Financiero, are in [stack-handoff.md](stack-handoff.md). The commit hashes below are those of their date: later restacks rewrote them.

Next piece of work: the Counter declaration page, planned in [ica-counter-declaration-rewrite.md](ica-counter-declaration-rewrite.md).

## Done on 2027-01-01 (bridge)

- A return adds up to line 40 or is not filed (`DeclarationCharges::assertAddUp`), also with a balance in favor.
- Staff can undo a payment they recorded on a slip; its receipt is annulled in Financiero and it may be paid and booked again in its next cycle.
- Returns and slips are in the daily comparison. Every ICA date is a day in Colombia.
- Generated returns (`IcaReturnsAddUpTest`) and the ICA flows of the both-apps suite (`tests/Bridge/IcaTaxTest`).
- Left: the contract has no example of an ICA void (adding one changes both repositories), and lines 26, 28 and 32 have no Financiero concept.

## Done in pass 2

| Commit | What |
|---|---|
| `9d234292` | **F.** Withholding (ReteICA) and self-withholding returns use the same engine and service. Rows are kept in `ica_tax_withholding_details`. Booked like Financiero's ReteICA screen: P11 tax, sanction codes, P16 interest. An annual draft prefills lines 27, 28, 29 and 32 (`IcaPrefill`) and flags typed values that differ. The SIMPLE regime is not filed; staff record DIAN's transfers instead (`ica_simple_transfers`). |
| `eff605c4` | **G.** `dfu:ica-tax` (`MigrateDfuIcaTax`, `Import\LegacyIcaImporter`, `IcaImportReport`). Sections: preflight, catalogs, registry, declarations, withholdings, payments and ledger, plus `--verify`, `--dry-run`, `--only`, `--report` and a lock. Idempotent on `legacy_id`. Logs to `dfu_migration_log` with sections `ica_tax.*`. Exit code 2 means it finished with warnings. |
| `41079264` | Counter sign-in is throttled to 5/min per e-mail and IP and 20/min per IP. Sign-up is limited to 5/min, new passwords need 8 characters, and the Spanish error message is fixed. **This belongs to the Counter itself.** It went in here because ICA signing relies on the password; since 2026-12-28 it is in `feature/entity-portals`. |
| `da5a7c1e` | **eCollect.** With `ica-tax` on, the ICA service code reads AMS slips (`EcollectIcaSlipLookup`): query by slip number and the notification pays it through `PaymentSlipService::recordPayment`, which queues the Financiero receipt. With the flag off nothing changes. |
| `67be6441` | **H and I.** The Counter portal, signing, the verification page, the declaration and slip PDFs (kit plus classic), the Office pages for portal requests, access codes, revocation and PDF downloads, and the reports (non-filers, late payers, income by activity). The Counter Home links ICA when the flag is on. `TaxpayerRegistration` is extracted from `IcaTaxpayerController`. |

New incremental tenant migrations: `2026_12_22_090000_create_ica_tax_withholding_and_simple_tables`, `2026_12_22_100000_add_legacy_receipts_to_ica_tax_payment_slips`, `2026_12_22_110000_create_ica_tax_counter_tables`.

### Security review of the Counter surface (H)

The review covered authorization, IDOR, rate limits and input validation. Fixed in this pass:

- **Authorization and IDOR.** A user reaches a taxpayer only through `ica_tax_representations`, which come from an access code or an approved request. The self-declared `CounterUser.identification_number` grants nothing. Every taxpayer, declaration, slip and PDF route checks `IcaPortal::representation`, `canSee` or `canEdit` and answers 404, not 403, so ids reveal nothing. Office drafts are hidden from the Counter. A slip without a number (imported) has no PDF.
- **Access codes.**
  - 10 characters from an alphabet without ambiguous letters, stored as a bcrypt hash, shown once.
  - Valid 1-90 days. A new code retires the old one.
  - Single use, spent under a row lock. Locked after 5 failures; the failure count is kept outside the transaction, so it is never rolled back.
  - One generic error for an unknown taxpayer, a wrong code or a locked code.
- **Registration requests.** The agent flags are `prohibited` from the Counter; only staff set them on approval. When the party already exists, the citizen's party data is dropped, so an approval cannot overwrite a known party's address or e-mail.
- **Input validation.** `SaveCounterDeclarationRequest` prohibits `manual_amounts`, `overrides`, `discount_percentage`, `interest_percentage`, `filed_on`, `paid_on` and `taxpayer_id`. Calculation is automatic only, with at most 12 installments and 50 activities. Identification fields are regex- and length-limited, and so are the login and register inputs.
- **Rate limits.**

  | Route | Limit |
  |---|---|
  | link | 5/min |
  | sign | 5/min |
  | registration | 5/min |
  | store, update | 20/min |
  | preview | 60/min |
  | slip | 10/min |
  | PDFs, public verification | 30/min |
  | sign-in | per e-mail and IP, and per IP |
  | sign-up | 5/min |

- **Signing.** The user re-types the password (`Hash::check`). AMS stores the IP, user agent and a sha256 of the lines. The verification code is 80 random bits, and the verification page masks the name and identification.

Left open:

- E-mail verification is not enforced: the Counter has no verification routes.
- Two users who both represent a taxpayer can see and edit each other's Counter drafts. This is by design: both act for it.
- The Office ICA preview uses `fetch` with an empty meta CSRF token. That is likely a 419 in production, from pass 1. The Counter sends the XSRF cookie instead. Fix the Office form the same way.

## Done in pass 1

**Workflow A (ledger categories).** Already on the ledger branch (`c65580d6`: `category`, `concept_code`, `period` on `treasury_transaction_lines`; `ImputationAllocator` orders by category). This branch only adds `LedgerConcept::ICA_SANCTION` (category sanction, after the administrative charge); property tax order is unchanged.

**Workflow D (port, schema, engine).**
- Tenant feature `ica-tax` (`TenantFeature::IcaTax`), off by default. Off is today's behaviour: ICA stays in Financiero, AMS only relays eCollect payments of Financiero liquidations (`EcollectAgentIcaLookupService`, `IcaPayment`), which this branch does not touch.
- One incremental tenant migration, `2026_12_21_130000_create_ica_tax_tables.php` (17 `ica_tax_*` tables); the baseline is untouched. Models, enums, factories and morph aliases under `App\Office\...\IcaTax`.
- Engine `IcaDeclarationEngine` with dated configurable concepts mapped to the fixed form lines 8-40, `LegacyRounding` (activity tax rounded to the thousand only when the year says so, fixing the old branch), sanctions (late filing per month or fraction with the UVT minimum, correction), discounts, daily or percentage interest, staff overrides with reason, and posting components per Financiero concept code. `LegacyIcaDefaults` installs concepts that reproduce Financiero's screen. Unit tests reproduce lines 8-40 (`tests/Office/Unit/IcaTax/IcaDeclarationEngineTest.php`).

**Workflow E (registry, staff filing, slips, posting).**
- Register (RIT): taxpayers are parties. The register form looks the number up (`ica_taxpayers.lookup`: AMS's party, or Financiero's `terceros` when the entity's Financiero shares them) and collects what Financiero's third-party rules require for a new party (document and person type, names or business name, address, DANE department and municipality, e-mail, Financiero regime code). The party is written through `PartyWriter` (`save`, or `ensureInFinanciero` when nothing was typed), so registering needs a Financiero that shares its third parties.
- `IcaFilingService` (draft, update, preview, file, correct, void) and `PaymentSlipService` (numbered slips above imported numbers, installments, daily interest to expiry, payment in ET art. 804 order). Filing charges the ledger and queues the posting in one transaction; a correction charges only the difference.
- Office pages: settings (year, concepts, activities, sanctions, calendar, discounts), taxpayers, dense declaration form with live preview, declaration page with slips. Permissions, route map, navigation group (only with the flag on), audit.
- Posting: `IcaTaxPostingHandler` builds `accrual`, `adjustment`, `void` and `receipt` for Financiero `api/ica-tax-posting.php`; they wait in the posting log until Financiero reports the `ica_tax_posting` capability.
- Financiero companion: `api/ica-tax-posting.php` and `modules/Tesoreria/IndustriaComercio/ContabilizacionIca.php` (type 3 accrual and adjustment, type 2003 reversal, ICA cash receipt with budget lines), idempotent on `posting_key` (`ams_ica_tax_postings`), balanced, closed-period checked. Doc: Financiero `docs/es/industria-comercio-ams.md`.

## Tests

The focused suites (one at a time; migrate the testing database first):

```
vendor/bin/sail artisan test --compact tests/Office/Unit/IcaTax tests/Office/Feature/IcaTax tests/Counter/Feature \
  tests/Office/Feature/Api/Ecollect tests/Office/Feature/TreasuryLedgerTest.php tests/Office/Unit/ImputationAllocatorTest.php \
  tests/Office/Feature/Audit/AuditCoverageTest.php tests/Office/Feature/Authorization \
  tests/Office/Feature/Navigation tests/Office/Feature/Parties
```

- Pass 1: `IcaDeclarationEngineTest` (unit), `IcaFilingTest`, `IcaTaxpayerRegistrationTest`, `IcaStaffFilingControllerTest`, `IcaTaxFlagsOffTest`.
- Pass 2:
  - `IcaWithholdingReturnTest` (unit) and `IcaWithholdingAndSimpleTest` (F).
  - `MigrateDfuIcaTaxCommandTest` (G, against a sqlite source).
  - `IcaEcollectSlipTest`, plus `PaymentNotificationTest`, which now turns `ica-tax` off for its Financiero-liquidation cases.
  - `tests/Counter/Feature/IcaTax/IcaTaxPortalTest` (portal end to end, IDOR, access codes, signing, registration and review, verification).
  - `IcaReportsAndDocumentsTest` (reports, PDFs in both looks).
  - `AuthenticatedSessionControllerTest` and `RegisteredUserControllerTest` (throttle, Spanish message, password length).
  - `AuditCoverageTest`, which excludes `AccessCode` and `DeclarationSignature`.
  - `IcaTaxFlagsOffTest`, extended to the SIMPLE, portal-admin and report routes, every Counter ICA route, the Home flag and eCollect.
- Cheap checks done in pass 2:
  - `php -l` on every changed PHP file;
  - pint;
  - commitlint on every message;
  - `vue-tsc`: no errors in any ICA file. The remaining errors are pre-existing legacy `pages_` files and `@/routes/site`.
- Financiero: `tests/Unit/Modules/Tesoreria/IndustriaComercio/IcaTaxPostingEndpointTest.php`, green in CI.

## Judgment calls (no user available; revisit if wrong)

- `ICA_SANCTION` stays on this branch, not the ledger branch: only ICA uses it.
- Registration requires the Financiero regime as a numeric code typed by staff (AMS has no copy of Financiero's `regimen` catalog) and DANE codes as text (AMS has no DANE catalog).
- Accounting rules in `ContabilizacionIca` are a proposal pending an accountant (plan section 4): two-account concepts book debit/credit by sign; single-account concepts (P11, advances, discounts) pair with concept 04's receivable; rounding goes to `CUENTA_MILES`; the first account of each side is used when a concept has several. Accruals take the next type 3 number; receipts write `tesoreciboscaja` tipo 2 with `id_recaudo` = AMS slip number.
- A void of a posting never booked answers `nothing_to_reverse`; a declaration that books nothing is recorded with type 0.
- Activating a concept stamps `financiero_account_confirmed_at` (staff confirm); an automatic check against Financiero's chart is left for pass 2.

Pass 2:

- **F.**
  - Withholding returns are booked P11 (tax), sanction codes and P16 (interest), with no discount, and line 38 is rounded to the thousand. P11 has no budget line in Financiero's `PRESUPUESTO` map; check with the accountant.
  - SIMPLE taxpayers are recorded as DIAN transfers and are never filed.
  - Prefill fills only blank lines and flags lines that were edited.
- **G.**
  - Imported debt is frozen: interest stays as Financiero computed it.
  - Financiero receipts become paid slips without a number (`legacy_receipt_id`).
  - The ledger opens without Financiero postings (note `LEDGER_NOTE`).
  - Filers who never registered are registered, with a warning.
  - CIIU rates are valid from 2000.
  - Concepts are installed from `LegacyIcaDefaults` only when none exist.
  - Lines 22 and 24 are imported without a concept code.
  - When a correction's `numcorreccion` does not match, the newest version is in force without `replaces_id`.
- **H.**
  - Representation comes only from an access code or an approved request.
  - Signing is password re-entry, not a certificate.
  - The Counter allows automatic calculation only.
  - Counter slips expire at the end of the month.
  - The access code is shown once, in the `office.info` flash.
  - With `ica-tax` on, eCollect pays only AMS slips. Open Financiero liquidations no longer resolve, so pay them before turning the flag on, or import them with `dfu:ica-tax` first.
- **I.**
  - The slip barcode reuses `PropertyTaxBarcodeService::fromCodes` with the ICA service code (default `02`) and the slip number as the consecutive, so the eCollect barcode path resolves the slip.
  - The reports are Inertia tables, not exports.
  - Late payers checks at most 2000 returns per year; non-filers lists at most 5000.

## Next

1. Get an accountant to approve the posting rules in `ContabilizacionIca`, including P11 without a budget line.
2. **Not done:**
   - Financiero's cash desk (`app/Treasury/CashReceipt/*`) does not look up AMS slips yet. A slip paid at the Financiero cash desk must be registered at the Office.
   - Financiero's ICA screens are not retired.
   - Certificates (paz y salvo ICA) are not built.
   - The Counter has only the guided form; the official-form view is not built.
   - The Counter has no e-mail verification.
3. Fix the Office preview's CSRF token: use the XSRF cookie, as the Counter composable does.
4. Run `dfu:ica-tax --dry-run --verify` on a copy of real data. Running it on live municipal data needs a separate yes.

## Working agreements

- One subagent per worktree does the work; the main session supervises. Worktrees live under `.claude/worktrees/<name>`; Financiero's under `/home/jhdg/ideal10/financiero-worktrees/<name>`.
- One test run at a time: all worktrees share one database.
- No AI attribution of any kind in commits or pull requests.
- A change goes in the branch that owns the feature, then branches above are restacked.
- Commit unfinished work as `wip:` with a note here; squash later. Push Financiero before AMS.
- Every AMS feature lands dark behind a tenant feature, with a flags-off test.

**Approved by the plan:** work on all stack branches and their Financiero companions; `--force-with-lease` pushes after a backup.

**Needs a separate yes:** merging to `main`, deploying, running the import on real municipal data, deleting branches or backups.

## Reading order

1. This file
2. [ica-tax.md](ica-tax.md)
3. [ica-tax-legacy-spec.md](ica-tax-legacy-spec.md)
4. [ica-tax-research.md](ica-tax-research.md) (snapshot; the plan wins where they differ)

## Deviations from the plan

- The register reuses `parties` through `PartyWriter`; there is no separate taxpayer bridge.
- Rate filters and caps are columns of `ica_tax_concept_rates` (`filters` JSON, `minimum_amount`, `maximum_amount`), not separate `concept_rate_filters`, `concept_caps` and `statutes` tables (statutes are a `statute_reference` text).
- Pass 2 adds `ica_tax_withholding_details`, `ica_tax_simple_regime_transfers`, `ica_tax_representations`, `ica_tax_access_codes`, `ica_tax_registration_requests` and `ica_tax_declaration_signatures`. Installments stay a column on the declaration and on the slip; there is no separate table.
