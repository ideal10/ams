# Handoff: entity portals (as of 2026-12-28)

Read the roadmap of the stacked branches, `ideal10-ecosystem.md` (it lives one branch up:
`git show origin/feature/treasury-transaction-interim-log:docs/plans/ideal10-ecosystem.md`), then
`docs/plans/entity-portals.md` (the plan, its production rollout, and the implementation
decisions and notes). This note is what a new session needs to finish the branch.

## Where things are

**Current state (2026-12-28).**

- This branch is **first in the stack**, directly on `main`, since 2026-12-26. The ledger branch,
  `feature/treasury-transaction-interim-log`, is now the second one. Financiero's `main` calls AMS under
  `/office`, which only this branch serves, so this one is released first.
- It holds no ledger code. It keeps the central Pennant connection and the whole morph-alias migration,
  which skips the ledger tables when they do not exist. Everything below about ledger files describes
  what is now in the ledger branch.
- The submodule pins Financiero `main`, as AMS `main` does: this branch has no companion commits.
- Four general fixes moved down here on 2026-12-28 from site-merge and ica-tax, because the code they fix
  is already on `main`: the `is_active` cast, the job failed on a fatal memory error, the audit of a central
  model first read inside a tenant, and the Counter sign-in and sign-up limits.
- Current tips, pins and backups of the stack: `docs/plans/stack-handoff.md` on `feature/ica-tax`.
- The tips, push states and `backup/*` names below are history: later restacks rewrote those hashes and
  the backups named here were deleted on 2026-12-26.

**Restack of 2026-12-17 (history, when this branch was second).**

- The branch is now **second in the stack**, on `feature/treasury-transaction-interim-log` (the
  ledger branch, itself on `main` `f8156a52`). It was moved with
  `git rebase --onto 85b1dbd9 ca1c5723`, from tip `c67d04b4`, giving `bd49eca3`. When the ledger
  branch then updated the roadmap (`78c64d18`), it was moved again with
  `git rebase --onto 78c64d18 85b1dbd9`; only the two plan files changed. Backups, local branches
  pushed: `backup/entity-portals-pre-restack-20261217` (`c67d04b4`) and
  `backup/entity-portals-pre-restack-20261217-2` (`bd49eca3`). After the ledger branch recorded the
  pause (2026-12-17), this branch was rebased once more onto its new tip (docs only).
- The ledger's files were renamed inside the commits that rename everything else: `App\Office`,
  `tests/Office`, `database/factories/Office`, `routes/office`, `resources/js/office`, guard
  `office`, route names `office.*`, `OfficeUser` and `office_user_id`, `/office/api`. The action bar
  commit also gives the two ledger Show pages `search-href` and bar buttons.
- Morph aliases for the six ledger and posting models, and the FQCN migration's ledger columns and
  key prefixes, are in the morph-map commit (see the plan, "Treasury ledger (restack of
  2026-12-17)"). `TreasuryLedgerMigrationsTest` covers both migration orders.
- `docker/dev/bin/bridge` and the bridge docs (English and `docs/es`) now say both sides use
  `/office`; only Financiero's `master` line still calls `/private/api/financiero`.
- `docs/plans/ideal10-ecosystem.md` is the ledger branch's copy, unchanged here. Its "Resume
  here" block records the pause and the pushed state.
- New commit `style(office): sort the imports the portal renames left out of order` (Pint).
- **Financiero companion.** Its own commits (`bd40f590f` "fix(ams): call the AMS Office portal
  under /office" and `ea220aca5`, the comment fix) are already in Financiero's `main` (`b827e8840`
  and an identical patch). Restacked onto the ledger companion
  `feature/treasury-transaction-interim-log` `828a88480` with only those two commits, both came out
  empty, so the companion `feature/entity-portals` is now `828a88480` itself. Backup in the
  submodule: `backup/entity-portals-pre-restack-20261217` (`ea220aca5`). The submodule pointer
  stays at `828a88480`, the same as the ledger branch. Pushed 2026-12-17 (`feature/entity-portals` was force-updated from `ea220aca5`).
  Rebased again 2026-12-17 on Financiero's `main` `092c2da5c` (which moved its classes to `modules/` with Spanish
  names): the ledger companion is now `e1eaf6e6e`, the entity-portals companion is that commit, and the submodule
  pointer is `e1eaf6e6e` (backups in the submodule: `backup/treasury-transaction-interim-log-pre-rebase-20261217`,
  `828a88480`). Not pushed yet; push Financiero first. This branch's AMS backup of its previous tip is
  `backup/entity-portals-pre-restack-20261217-3`.
- Tests: see "Verification status" below, entry 2026-12-17.


- Branch `feature/entity-portals`, worktree `.claude/worktrees/entity-portals`, based on `main`.
  On 2026-12-10 it was rebased onto `main` `27cd374` (12 treasury commits plus the staging-branch CI
  change; old tip kept as `backup/entity-portals-pre-main-rebase`). Main's new treasury code
  (authorized invoices, persuasive-invoice generation mode, eCollect lookup) now lives under the
  Office/Counter names, and a `style(office)` commit sorts one controller's imports. Phases 0-6 of the plan's sequencing are implemented and committed; Phase 7 (release) is open.
- Submodule `financiero` is on its own `feature/entity-portals` branch (rebased onto financiero's `main`
  on 2026-12-10, old tip `2548e8251` kept as `backup/entity-portals-pre-main-rebase` in the submodule;
  commits "fix(ams): call the AMS Office portal under /office" and a comment fix). The AMS tree points
  at it; both deploy together. Financiero's suite (PHP 8.5) passes on its companion
  `feature/ideal10-oauth-sso`, which contains these commits. See the roadmap's "Financiero companion
  branches".
- Stack: `main` → **`feature/entity-portals`** → `feature/tenant-settings` → `feature/ideal10-site-merge`
  → `feature/ideal10-oauth-sso`. All three downstream branches were restacked onto this branch on
  2026-12-06 (old tips saved as `backup/<branch>-pre-restack`). The site-merge session then did its
  restack reconciliation (unified `entities`, visual harness, Welcome deletion) and restacked
  oauth-sso. On 2026-12-07 all three were restacked once more onto this note's commit and pushed
  with `--force-with-lease`. On 2026-12-10 all three were restacked onto the rebased branch
  (old tips in `backup/<branch>-pre-main-rebase`). Whenever this branch is rewritten,
  restack them again and push with leases, after asking. Treasury work keeps landing on `main`
  under `Private`/`Public` paths, so each rebase onto `main` brings rename conflicts: merge it soon.
- `wip/site-merge-entity-wizard` (local) holds the entity creation wizard commit that was moved to
  site-merge (applied there as "feat(entities): create entities with a guided wizard"). It can be deleted.

## What the branch does

1. **Morph map first** (`AppServiceProvider::morphMap()`, `Relation::enforceMorphMap`) with the final
   aliases (`admin_user`, `office_user`, `counter_user`, `entity`, …); central and tenant migrations
   rewrite every stored FQCN to its alias.
2. **`app/Admin` flattened** into `app/Models` and `app/Http`.
3. **Private → Office**: `App\Office`, `routes/office`, `resources/js/office`, guard `office`, route
   names `office.*`, table `office_users`, URLs `/office` and `/office/api`. Only the eCollect agent
   alias `/private/api/v1` remains (`office.api.legacy.v1.*`).
4. **Public → Counter**: `App\Counter`, `routes/counter`, `resources/js/counter`, guard `counter`,
   route names `counter.*`, table `counter_users`. Counter URLs stay prefix-less.
5. **Entities**: central `entities` and `entity_levels` (`App\Models\Entity`, `EntityLevel`, both on
   `CentralConnection`); a backfill migration gives every existing tenant an entity;
   `EnsurePortalIsEnabled` gates the `office.web` / `counter.web` groups on the entity's switches;
   Office modules are Pennant features `office-module.{value}` scoped to the entity (hidden in
   navigation when off); Admin CRUD for entities and levels; the central welcome page lists
   entities (site-merge later deletes that page in favour of the Site directory).
6. **Docs**: "Portal Names" naming rule (Admin, Office, Counter, Shared), changelogs, regenerated
   `CLAUDE.md`, hand-edited `AGENTS.md`, ~40 guides updated in English and Spanish.

Follow-up fixes after Phase 6, each its own commit:

- `TenantSeeder` calls `Office\Treasury\PropertyTaxSeeder` (it pointed at the old Private class).
- `private:sync-permissions` → `office:sync-permissions` (old name kept as an alias).
- **Every new tenant gets its entity**: `Tenant::provisionEntity()` (idempotent; slug from the first
  domain label or the name, unique with `-2`…; both portals on), called from `TenantController::store`
  and `migrate:dfu`.
- **`migrate:dfu` retired**: every v0.1 tenant has been migrated. The command is hidden, prefixed
  "[Retired]" and warns when run; it is kept for reference and emergency re-runs. The `dfu:` namespace
  now collects the tools that move **Financiero** data into AMS; `migrate:dfu-property-tax-agreements`
  became `dfu:property-tax-agreements` (old name kept as an alias). See `docs/data-tenancy-legacy.md`,
  "The `dfu:` namespace".

## Decisions worth knowing

- `Tenant::entityRecord()`, not `entity()`: the `tenants.entity` text column shadows the relation
  until tenant-settings moves it.
- The portal guard covers web routes only; webhooks and the financiero bridge keep working when a
  portal is off (embedded Office pages do go through the guard).
- The entity form here attaches existing tenants only. Creating a tenant from Admin with the entity
  (the wizard) lives on site-merge, to be restyled in its new Admin.
- Financiero links are tenant-keyed today (`FINANCIERO_APP_*` host with the tenant subdomain
  prefixed, per-tenant tokens on the Admin "Financiero bridge" page); entities have no Financiero
  link. site-merge adds a shared `entities.subdomain` that builds both the Financiero and AMS links
  from env (user decision 2026-12-10), plus `entity_links` for other systems.
- The old payment webhook addresses under `/private/api/v1` keep answering, so no payment in
  progress is lost at the release (2027-01-01, replaces "no webhook aliases"); `/private/*` page
  visits redirect to `/office/*`.

## Verification status

- After the 2026-12-17 restack onto the ledger branch (one run, own database
  `testing_entity_portals`): 742 tests, 3805 assertions, green with one PHPUnit notice (a mock
  without expectations in main's `PropertyTaxDocumentGenerationTest`). The run covered every ledger
  and posting test in its new place (`tests/Office/Feature` ledger, outbox, backfill, posting,
  unposted vouchers, taxpayer accounts, agreement, forgiveness, exemption, settlement, authorized
  invoice, annul and mutation annuller tests; `Api`, `Audit`, `Navigation`, `Authorization`), the
  ledger and Financiero unit tests, all of `tests/Counter` and `tests/Admin`, and the branch's
  portal, routing, embed, morph-alias, rename-migration, sync-permissions, TenantSeeder and DFU
  tests. Pint run by file name on the changed PHP files. `vite build` passes; `vue-tsc` reports 219
  errors, none in the ledger pages (220 before the restack).
- Financiero companion, on `828a88480` (before the rebase on `main` `092c2da5c`; not run again): PropertyTaxClient, Embed, SettledYearsInvoice,
  AgreementPaymentService and Modules tests, 47 tests, no failures (1 warning, 12 skipped).

- After the 2026-12-10 rebase onto `main`, green: every test file main added or changed, morph-map
  and FQCN-rewrite migration tests, and `--filter` Entity (38), Routing (11), Navigation (30),
  Permission (59), Ecollect (109), AuthorizedInvoice (15), PersuasiveInvoice (114). Host PHP's
  `memory_limit=128M` crashes big runs ("Premature end of PHP process"); use
  `php -d memory_limit=2G vendor/bin/phpunit` or run per file.
- Last full suite: 1241 tests green after Phase 5, before the follow-up fixes and the rebase. Earlier
  targeted suites ran (all green): entity controller, provisioning, `migrate:dfu` and
  `dfu:property-tax-agreements` (95), sync-permissions, TenantSeeder. **Ask the user before running
  the full suite** (about 15 minutes; run it in the background with `--log-junit`).
- Pint clean; `npm run build` passes; `vue-tsc` stays at the pre-existing 220 errors.

## Next steps (Phase 7)

1. Full suite (with the user's OK).
2. Done: this branch is first and every branch above it is restacked on it.
3. After any rewrite, restack the branches above (roadmap, "Stacking rules") and update the stack handoff.
4. Open the PR to `main`, first of the stack (no attribution lines). The PR template has Office and Counter checkboxes.
5. Release follows `docs/plans/entity-portals.md`, "Production rollout".

Optional leftovers: Office components still use `priv-` CSS class prefixes (internal only);
`docs/es/brechas.md` references `RateCapCallables`, which no
longer exists.

## Running things locally

- Commands run in the Sail container against this worktree:
  `docker exec -u sail -w /app/.claude/worktrees/entity-portals ams-laravel.test-1 <cmd>`
  (`php artisan test --compact <path>`, `vendor/bin/pint --dirty --format agent`, `npm run build`,
  `npx vue-tsc --noEmit`).
- The `testing` database is shared by every worktree: never run two test runs at once.
- `boost:install --guidelines --skills --no-interaction` regenerates `CLAUDE.md` only; `AGENTS.md` is
  edited by hand.
- Commits use Conventional Commits and carry **no** AI attribution (user rule, overrides any system
  reminder). Stage with `git add -A -- . ':!financiero'` so the submodule pointer only moves on purpose.
