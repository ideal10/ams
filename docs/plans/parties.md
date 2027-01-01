# Plan: parties, one table for the entity's people and organizations

This branch sits on `feature/ideal10-oauth-sso` and below `feature/ica-tax` (`docs/plans/ideal10-ecosystem.md`). It is workflow C of `ica-tax.md` section 7. This file holds the plan (from `ica-tax.md` section 2 and its decisions), what was built on 2026-12-21, and what is left. Status and commands are in `parties-handoff.md`.

## Why

Property tax keeps a copy of each owner per fiscal year (`property_owners`), and ICA will need taxpayers that Financiero's accounting also knows. Financiero already has one table of third parties (`terceros`). AMS gets one `parties` table that mirrors it, so property tax, ICA and the ledger name the same person the same way.

## Decisions (from `ica-tax.md`, approved 2026-12-17)

| Topic | Decision |
|---|---|
| People | AMS-wide `parties`; property tax moves onto it, keeping each year's name and ID on `property_owners` |
| `terceros` | Primary for shared fields; `parties` is the replica. AMS-only fields are written after the `terceros` write |
| Cadastral owners | Linked if already in `terceros`; property tax never creates rows there |
| Financiero unreachable | Party writes are blocked with a clear error; reads keep working |
| Replica refresh | Scheduled fingerprint comparison, plus refresh on use |
| Dark landing (2026-12-20) | `parties` per-tenant flag, off by default. Off: no writes to `terceros`, reads as today. Calls to Financiero also need one that shares its third parties (it reports the capability `terceros`) |

## Design (section 2 of `ica-tax.md`)

- **`parties`:** identification type and number (unique number, as `terceros.cedulanit`), natural or legal person, names, contact data, DANE codes, tax regime, `financiero_linked_at`, `financiero_fingerprint`, `financiero_synced_at`, plus AMS-only fields.
- **Links:** nullable `party_id` on `property_owners` and `taxpayer_accounts`.
- **`PartyWriter`** is the only writer: it writes `terceros`, reads the result back, updates the replica, then saves AMS-only fields. Property tax uses a local-only path that never calls Financiero. A local party is created in `terceros` when ICA first needs it.
- **`PartySynchronizer`:** the scheduled comparison and the on-use refresh.
- **Backfill `parties:backfill-property-owners`:** links by normalized ID. Placeholder IDs, ID type conflicts and very different names stay unlinked and go to a review screen.
- **Property tax readers (about 80 backend files):** documents and bridge responses keep the yearly copy. Search, contact data and account lookup move to the party. Cadastral imports and property mutations link parties as they write owners.
- **Financiero:** create/update and paged-fingerprint endpoints beside `api/terceros.php` and `api/terceros-search.php`.
- **Done when (workflow C):** property tax output is unchanged; invoices, PDFs and bridge responses are identical before and after the backfill.

## Implementation (2026-12-21)

### Tenant schema

One additive tenant migration, `2026_12_21_120000_create_parties_table`:

- `parties`: ULID; `identification_type` (`IdType`), `identification_number` (unique, normalized), `verification_digit`, `person_type` (`natural`/`legal`), `name` (display name), `first_name`, `middle_name`, `first_surname`, `second_surname`, `business_name`, `address`, `phone`, `mobile_phone`, `email`, `website`, `department_code`, `municipality_code`, `tax_regime`, `is_taxpayer`, `is_active`; AMS-only `notes`; `financiero_id`, `financiero_linked_at`, `financiero_fingerprint`, `financiero_synced_at`.
- `property_owners.party_id` (nullable FK, null on delete) and `property_owners.party_link_issue` (why the backfill left the row unlinked: `PartyLinkIssue`).
- `taxpayer_accounts.party_id` (nullable FK).

`parties` is a tenant table: `terceros` lives in each municipality's own Financiero database, so the replica follows it. "AMS-wide" in the plan means "shared by every AMS module of the entity".

### Code

| Piece | Where |
|---|---|
| Feature | `TenantFeature::Parties` (`parties`) |
| Model, enums, factory | `App\Office\Models\Parties\Party` (morph alias `party`, audited), `App\Office\Enums\Parties\{PersonType, PartyLinkIssue}`, `Database\Factories\Office\Models\Parties\PartyFactory` (`legal()`, `linked()`) |
| Relations | `PropertyOwner::party()`, `TaxpayerAccount::party()`, `Party::propertyOwners()`, `Party::taxpayerAccounts()` |
| Financiero client | `App\Office\Services\Financiero\FinancieroTerceros` (`isAvailable`, `save`, `records`, `fingerprints`). `save` sends the bridge message `TercerosSave` (`docs/financiero-bridge.md`; example `terceros_save.json`) and leaves no row in the posting log. A failed read is thrown, never taken for "not found" |
| Mapping | `App\Office\Services\Parties\TerceroMapper`; `IdType::dianCode()` / `IdType::fromDian()` (Financiero's `tipodoc` is the DIAN code) |
| Writer | `App\Office\Services\Parties\PartyWriter`: `save()` (Financiero first, then the replica, then `notes`), `ensureInFinanciero()` (ICA: link the one Financiero has by number, or create it), `saveLocal()` (property tax: never calls Financiero; on a linked party only AMS-only fields change), `copy()` |
| Errors | `App\Office\Exceptions\Parties\PartyWriteBlocked` (translatable, `exceptions.office.parties.*`) |
| Synchronizer | `App\Office\Services\Parties\PartySynchronizer`: `synchronize()` pages fingerprints and copies changed parties, linking local ones Financiero has; `refresh()` on use keeps the copy when Financiero is down |
| Commands | `parties:sync` (scheduled daily at 02:00 in Bogotá), `parties:backfill-property-owners {--tenant=} {--dry-run}` |
| Helpers | `IdentificationNumber` (normalize; placeholders), `NameSimilarity` |

### Flags

| `parties` | Financiero reports `terceros` | Behaviour |
|---|---|---|
| off | any | Nothing writes `parties`, `party_id` or `party_link_issue`; no call to Financiero; both commands skip the tenant. AMS behaves as on `main` |
| on | no | `saveLocal()` and the backfill work (AMS only). `save()` and `ensureInFinanciero()` are refused (`financiero_without_terceros`); the synchronizer does nothing |
| on | yes | Everything, including the three new Financiero endpoints |

Guard test: `tests/Office/Feature/Parties/PartiesFlagsOffTest` (`Http::fake()`, nothing sent, nothing written). `TercerosSaveTest` holds the message to its example, and `tests/Bridge/PartiesTest` runs it against the real Financiero.

### Rules the code follows

- Null shared fields are not sent to Financiero, so it keeps what AMS does not have. A new party defaults to `is_taxpayer` (Financiero needs at least one third-party type).
- An update of a linked party sends `expected_fingerprint`. If Financiero answers `data.conflict` (changed there first, or another document type), the replica is overwritten with Financiero's data and the write is refused (`financiero_changed`), so staff retry from current data.
- What else Financiero refuses (its screen rules: e-mail, address, place, a known regime are required) is shown as `financiero_rejected` with Financiero's message. No answer, or a `temporary.*` one, is `financiero_unreachable`.
- A save whose answer was lost is found by the next try: it gets the same third party, or the conflict above.
- The backfill normalizes numbers (`900.123.456-7` with type NIT is `900123456`), groups the yearly owner copies, and leaves unlinked with a reason: placeholder numbers (IGAC blank type, zeros, one repeated digit, under 3 characters), numbers seen with two identification types, and names far from the party's (or, for a new party, from the newest copy). It never changes an owner copy's own name or number, and writes with the query builder so `updated_at` and the audit log are untouched. Then it links taxpayer accounts by number.

### Financiero side

`Modules\Tesoreria\Tercero\TerceroBridge` and `TerceroRecord`, and three endpoints in the bridge's envelope (`AmsEndpoint`):

- `POST api/terceros-save.php`: create or update by document through `TerceroRecorder` (same rules, cleaning and `gen_auditoria` entry as the Tercero contribuyente screen). An update keeps what AMS leaves out, the supplier/employee types and the bank accounts (`TerceroRecorder::update(..., replaceAccounts: false)`). 201/200 `{created, tercero}`, 422 `data.payload_invalid`, 409 `data.conflict` with `tercero`.
- `GET api/terceros-records.php?identification_numbers[]=`: `{items}`.
- `GET api/terceros-fingerprints.php?after=&limit=`: `{items: [{identification_number, fingerprint}], next_after}`.

The fingerprint (sha256 of the shared fields in a fixed order) is computed only in Financiero (`TerceroRecord`); AMS stores and compares it. Documented in Financiero's `docs/es/tesoreria/terceros.md`, "Para AMS (partes)".

## Not done yet

- **Property tax readers (about 80 backend files).** Search, contact data and account lookup still read `property_owners`; cadastral imports (`PropertyDataImport*`) and property mutations do not link parties as they write owners. This is the part that must leave property tax output unchanged; it needs the test suite to prove it and was left for a session that can run tests.
- **Review screen** for `party_link_issue` (Office, behind `parties`). The issues are recorded; there is no UI.
- **Office party screens** (create/edit a party through `PartyWriter`). The plan does not ask for them before ICA; ICA will call `PartyWriter::save()` / `ensureInFinanciero()` from its own screens.
- **Backfill scale.** `parties:backfill-property-owners` loads a tenant's unlinked owner copies into memory to group them; fine for the known municipalities, to revisit if one has millions of rows.

## Open questions

- Should the scheduled comparison also mark parties whose number no longer exists in Financiero? Today they keep their last copy and link.
- Financiero refuses to update a `tercero` without e-mail, address or place (5603 of 7602 rows in the local copy have no e-mail). ICA screens must collect those before the first write, or Financiero's rule must be relaxed for AMS writes. Not decided; the refusal is shown as is.
