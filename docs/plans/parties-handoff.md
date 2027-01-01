# Handoff: parties (as of 2026-12-28: core implemented dark, no PR yet)

Read `docs/plans/parties.md` first (decisions, design, what was built and what is left), then this note. The roadmap is `docs/plans/ideal10-ecosystem.md`.

## Where things are

- This branch sits on `feature/ideal10-oauth-sso` and below `feature/ica-tax`. The order of the stack is in `docs/plans/ideal10-ecosystem.md`, "Landing order"; the current tips, pins and backups are in `docs/plans/stack-handoff.md` (on `feature/ica-tax`). Tips, base commits, push states and `backup/*` names below are history: those hashes were rewritten by later restacks and the backups named here were deleted on 2026-12-26.
- AMS `feature/parties` was created on oauth-sso `53c9a925` and pushed with `-u` (new branch, no backup needed). Worktree `.claude/worktrees/parties` (own `vendor`, `node_modules`, `.env`, copied with `cp -a`).
- Financiero companion `feature/parties`: created on the oauth-sso companion `6ecb4490c` (on `main` `df4ab5f05`), tip `86adfa6b1`, pushed with `-u`. Worktree `/home/jhdg/ideal10/financiero-worktrees/parties`. The AMS `financiero` submodule pointer was not moved (same rule as oauth-sso).

## What was done

AMS commits (by subject):
- `feat(parties): add the tenant parties table behind the parties feature`: migration `tenant/2026_12_21_120000_create_parties_table`, `Party`, `PersonType`, `PartyLinkIssue`, `PartyFactory`, morph alias `party`, `party()` on `PropertyOwner` and `TaxpayerAccount`, `TenantFeature::Parties`, `IdType::dianCode()` / `fromDian()`.
- `feat(parties): write parties through Financiero terceros first`: `FinancieroTerceros`, `TerceroMapper`, `IdentificationNumber`, `NameSimilarity`, `PartyWriter`, `PartySynchronizer`, `PartyWriteBlocked` and its `exceptions.office.parties.*` messages; `PartyWriterTest`, `PartySynchronizerTest`, `PartyMappingTest`.
- `feat(parties): backfill property owners and sync parties from the console`: `parties:backfill-property-owners`, `parties:sync` (scheduled daily at 02:00 in Bogotá, in `routes/console.php`); `BackfillPartiesFromPropertyOwnersTest`, `PartiesFlagsOffTest`.
- `docs(plans): add the parties plan and handoff and update the roadmap`.

Financiero commits (`feature/parties`):
- `feat(terceros): let AMS save terceros and compare their fingerprints` (`573054397`): `TerceroBridge`, `TerceroRecord`, `TerceroConflict`, `TerceroRecorder::update(..., replaceAccounts)`, `api/terceros-save.php`, `api/terceros-records.php`, `api/terceros-fingerprints.php`; `TerceroBridgeTest`, `TercerosEndpointsTest`.
- `docs(terceros): describe the endpoints AMS parties use` (`86adfa6b1`): `docs/es/terceros.md`, "Para AMS (partes)".

## Flags off (what deploying this branch changes)

With `parties` off for a tenant (the default):
- nothing writes `parties`, `property_owners.party_id`, `property_owners.party_link_issue` or `taxpayer_accounts.party_id`;
- AMS calls none of the new Financiero endpoints, so it works against an old Financiero unchanged; `api/terceros.php` and `api/terceros-search.php` are untouched;
- `parties:sync` and `parties:backfill-property-owners` print "skipped" for the tenant;
- no screen reads parties yet, so every page and document reads the yearly owner copies as before.
- Covered by `tests/Office/Feature/Parties/PartiesFlagsOffTest` (also `parties` on with a Financiero that does not share its third parties: only the AMS-only path works, nothing is sent).
- What changes anyway: the additive tenant migration (empty table, three nullable columns) and the daily `parties:sync` schedule entry, which skips every tenant until `parties` is on and its Financiero reports `terceros`.

On Financiero, the three endpoints are new files; `TerceroRecorder::update()` keeps its old behaviour by default (`replaceAccounts: true`).

## Judgement calls

- **Tenant table.** `terceros` is per municipality, so `parties` lives in the tenant database; "AMS-wide" in the plan is read as "shared by every AMS module of the entity".
- **Reuse Financiero's screen code.** The save endpoint goes through `TerceroRecorder`/`TerceroForm`, so AMS writes get the same validation, cleaning (upper case, `replaceChar`, `strClean`) and `gen_auditoria` entry as the Tercero contribuyente screen. Consequence: Financiero refuses AMS writes without e-mail, address and place, and AMS shows that refusal (open question in `parties.md`).
- **Updates keep what AMS does not manage.** Supplier/employee types and bank accounts are always kept; null shared fields are not sent. To allow that, `TerceroRecorder::update()` got a `replaceAccounts` parameter (default true, so the screen is unchanged).
- **Optimistic concurrency by fingerprint.** Updates of linked parties send `expected_fingerprint`; a `data.conflict` refreshes the replica and refuses the write. Another document type is also a conflict.
- **The save is a bridge message without a row in the posting log** (`TercerosSave`). Staff wait for it and are told when it was not saved; a row would send it again later, after they were told it was lost.
- **The fingerprint is computed only in Financiero** (`TerceroRecord`); AMS never recomputes it.
- **`is_taxpayer` reads `1` or `S`.** The current screens store `1`/`0`, older rows `S`; `api/terceros.php` (master) only reads `S` and was left alone.
- **A new party is a taxpayer by default** when written to Financiero, because Financiero requires at least one third-party type.
- **Local parties are linked by the synchronizer**, not by the backfill: the backfill never calls Financiero, and `parties:sync` links any local party whose number Financiero has, taking Financiero's data. This is how "cadastral owners are linked if already in `terceros`" is met without property tax creating rows there.
- **Backfill review reasons live on `property_owners.party_link_issue`** instead of a separate table; the review screen is not built.
- **NIT verification digits** are stripped only when the type is NIT (or foreign NIT) and the number ends in `-d`.
- **Names:** "close" means equal after accents and punctuation, one name's words all in the other, or 75% `similar_text`. Thresholds are a first guess; the review list is the safety net.
- **Scope cut:** the property tax readers (about 80 files), importer and mutation linking, the review screen and Office party screens were not done (see `parties.md`, "Not done yet"). They change property tax behaviour and need test runs, which were deferred in this session.

## Tests

The full AMS suite of this branch passed on 2026-12-26 (2,240 tests).

AMS, focused (after a server restart, first `php artisan migrate:fresh --seed --no-interaction --force --env=testing` with the same environment):

```
docker exec -u sail -e DB_HOST=mariadb-testing -e DB_DATABASE=testing_parties ams-laravel.test-1 bash -lc 'cd /app/.claude/worktrees/parties && php artisan test --parallel --processes=$(nproc) --compact --filter="Parties|PartyWriter|PartySynchronizer|PartyMapping|TenantFeaturesOffTest|MorphMapTest|AuditCoverageTest"'
```

AMS, full:

```
docker exec -u sail -e DB_HOST=mariadb-testing -e DB_DATABASE=testing_parties ams-laravel.test-1 bash -lc 'cd /app/.claude/worktrees/parties && php artisan test --parallel --processes=$(nproc) --compact'
```

Financiero (`/home/jhdg/ideal10/financiero-worktrees/parties`, needs `vendor` and `PROPERTY_TAX_TEST_DB_*` for the database tests):

```
vendor/bin/phpunit tests/Unit/Modules/Tesoreria/Tercero
```

## Next

1. Move the property tax readers onto parties (search, contact data, account lookup), link parties in cadastral imports and property mutations, and prove invoices, PDFs and bridge responses are identical before and after the backfill.
2. Build the Office review screen for `party_link_issue`.
3. Done: `feature/ica-tax` is built on top; ICA uses `PartyWriter::save()` / `ensureInFinanciero()` for its taxpayers.
