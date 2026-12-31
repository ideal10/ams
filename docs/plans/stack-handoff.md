# Stack handoff for the next session (updated 2026-12-30)

Read this first. It indexes the per-branch handoffs instead of repeating them.
It lives on `feature/ica-tax`. `feature/document-management` (written by Omar) is
the tip of the stack and is restacked with every other branch.

## 1. The stacks

AMS (`ideal10/ams`), all based on AMS `main`, each branch contains its parent. The tips
are the branches themselves (`git log -1 origin/<branch>`):

| # | Branch | Handoff |
|---|---|---|
| 1 | feature/entity-portals | [entity-portals-handoff.md](entity-portals-handoff.md), [entity-portals-combined-handoff.md](entity-portals-combined-handoff.md) |
| 2 | feature/treasury-transaction-interim-log | [treasury-transaction-interim-log.md](treasury-transaction-interim-log.md) |
| 3 | feature/ideal10-site-merge | [ideal10-site-merge-handoff.md](ideal10-site-merge-handoff.md) |
| 4 | feature/ideal10-oauth-sso | [ideal10-oauth-sso-handoff.md](ideal10-oauth-sso-handoff.md) |
| 5 | feature/parties | [parties-handoff.md](parties-handoff.md) |
| 6 | feature/ica-tax | [ica-tax-handoff.md](ica-tax-handoff.md) |
| 7 | feature/document-management (Omar) | document-management-handoff.md and internal-audit-handoff.md, on that branch |

**Four branches folded into entity-portals** (2026-12-29, the user's decision):
tenant-settings, admin-command-runner, pdf-document-restyle and office-stylebook. The
stylebook look of the screens that later branches add is in the commits that create
those screens (2026-12-30), so no branch converts anything from Bootstrap. The numbers
in older entries below are those of the ten-branch stack.

**Branches 1 and 2 swapped** (2026-12-26, the user's decision). Financiero's `main`
calls AMS under `/office`, which only `feature/entity-portals` serves, so that branch
now comes first and each one can be released on its own. The code at the tip of
the pair, and of every branch above it, is identical to before the swap. What
changed inside:

- `feature/entity-portals` no longer contains any ledger code. It keeps the central
  Pennant connection (its entity switches need it) and the whole morph-alias
  migration, which skips the ledger tables when they do not exist.
- The ledger's commits are rewritten with the Office and Counter names. Its
  2026_12_03 migrations now normally run after the 2026_12_06 renames;
  `TreasuryLedgerMigrationsTest` covers both orders.
- Only the branch tips were tested, not each commit in between. In the ledger branch,
  `TreasuryLedgerMigrationsTest` names tables that a few later commits create.
- The roadmap and the per-branch handoffs describe the new order since 2026-12-28.

`feature/entity-portals` pins Financiero `main`. The rest of the stack pins Financiero
`feature/ams-integration` through the last commit of
`feature/treasury-transaction-interim-log`, and has no other pin commits. AMS `main` still
pins `b8d88dd53`, from before Financiero's `main` was rewritten: that commit is only on
Financiero's `feature/stylebook-pilot`, so keep that branch until entity-portals is merged.

**Restack set** (user's decision, 2026-12-26: `feature/document-management` is part
of it). Every restack covers all seven branches, from the tip down:

1. `git fetch origin`; if a remote branch has commits we don't have, stop and ask.
2. Work on the main checkout, the only one since 2026-12-30: rebase
   `feature/document-management` with `git rebase --update-refs`, which moves the others.
3. Run `just test-all` on each changed branch and push as in section 8, bottom-up. Pushing
   `feature/document-management` deploys AMS staging, and Omar must reset to it.

Ecosystem overview: [ideal10-ecosystem.md](ideal10-ecosystem.md). Grand plan
(outside the repo): `/home/jhdg/.claude/plans/3c1a11a5-900d-4bde-b70e-b2788f9929e4-drafts/plan-for-review.md`.

Financiero (`ideal10/financiero`): one branch, `feature/ams-integration`, on its `main`. On
2026-12-30 it replaced the five companion branches (interim-log, site-merge, oauth-sso,
parties and ica-tax, plus entity-portals, which had no commits of its own), which were
deleted with their `backup/*-2026-12-26` copies. It holds their 28 commits, one of which
(the reflect cash receipt test) went to `main` instead, and it only receives new commits.
Its full suite passes with a database (7,951 tests, 8 skipped).

There is no staging squash commit any more (dropped 2026-12-25 at the user's
request: both stacks are to be tested locally instead). Code that companions
need and that belongs on `main` itself goes on `main` as standalone commits.

### 2026-12-28: commits moved to the branch they belong to, one source for the order

- **To entity-portals**, general fixes to code that is already on `main`: the `is_active`
  cast, the job failed on a fatal memory error and its test fixture, the audit of a central
  model first read inside a tenant (its test now reads `AdminUser`, which that branch has),
  and the Counter sign-in and sign-up limits (with Omar's correction of their test).
- **To the ledger branch**, Office treasury work that was in site-merge: the property
  picker, the flashed non-field errors, the link to the interest rates page, and the
  flashed posting retry and resolve errors. Its Tailwind look stays in site-merge.
- **document-management** now contains the Counter ICA rewrite plan, which it lacked.
- The code at the tip is the same as before, except one unused import that is gone and the
  model that audit test reads.
- **One source for each fact:** the order is in `ideal10-ecosystem.md`, "Landing order"
  (edited only on the ledger branch), and tips, pins, backups and test results are here.
  The other plans and handoffs point to both. Three branches had edited their own copy of
  the roadmap; every branch from the ledger up now carries the same one.
- The tips this replaces: entity-portals `7425de41`, interim-log `82b844d9`, tenant-settings
  `f8c71f0b`, admin-command-runner `9c695437`, pdf-document-restyle `9574d92f`, site-merge
  `ab565c0c`, oauth-sso `c87ae88a`, parties `c9d6bd6d`, ica-tax `922ab8a2`,
  document-management `a0312f2f`.

### 2026-12-26 (evening): PHP 8.6, help and publications

- **AMS `main` runs on PHP 8.6** (Omar's decision: straight on `main`, and the stack
  rebuilt on it). Images, CI and docs move to 8.6; `composer.json` still allows 8.5.
  It needed Laravel 13.48.0, PHPUnit 13.5.6 and tenancy 3.10.1. phpredis is
  compiled from source, as Xdebug is in development. Financiero stays on 8.5.
- Laravel 13.48 is stricter in two ways that new tests must respect: the test case
  has a public `query()`, so no helper may use that name, and `morphTo` refuses a
  class name where the alias is required (use `getMorphClass()`).
- **Site-merge has what ideal-10.com gained up to `58968e1`**: Financiero's help and
  general publications, written in the Admin and served through the bridge
  (`/office/api/financiero/content`, ability `content:read`). Details in
  [ideal10-site-merge-handoff.md](ideal10-site-merge-handoff.md).
- **New Financiero companion `feature/ideal10-site-merge`**, below oauth-sso's: it reads
  that content from AMS instead of ideal-10.com. oauth-sso, parties and ica-tax were
  rebased on it, and the AMS pin follows.
- **Order when releasing it:** AMS before Financiero, unlike the rest. The other
  way around, the help does not load until AMS has the routes.
- When pushing a rewrite of both repositories: Financiero first (the
  AMS pin needs its commits), then AMS `main`, then the AMS branches bottom-up.
  Everyone must reset their local copies of these branches in both repositories.
  The tips they replace: entity-portals `449f1d82`, interim-log `f1f486c7`,
  tenant-settings `cafff27e`, admin-command-runner `b066976d`, pdf-document-restyle
  `b285cbe4`, site-merge `598deca0`, oauth-sso `405e7525`, parties `a2cceb1b`, ica-tax
  `ade766dd`, document-management `7a8c7582`; in Financiero, oauth-sso `bf685652f`,
  parties `c41c4d780`, ica-tax `47a3cd01b`.
- Not tried in a browser. The `ideal10-*` visual baselines must be captured again.

### 2026-12-23 to 2026-12-26: what changed

- **Financiero `main` rebased onto `master`** (hotfix PRs up to #59), then the
  squash was dropped. Two classes the companions used only existed in the squash,
  so they moved to `main` as standalone commits: the user directory
  (`App\Identity\Identity::users()`, guard test `UserTableGuardTest` plus
  `tools/identity/user-table-inventory.php`) and `TerceroRecord`.
- **Duplication removed on Financiero `main`** (rule "One job, one piece of code"
  in its `CLAUDE.md`; the same rule is "Reuse Before Writing" in AMS's
  `.ai/guidelines/ams-internal-docs.md`, `CLAUDE.md`, `AGENTS.md`):
  - every third-party display name goes through `TerceroRecord::name()` /
    `nameSql()` (53 sites). Rule and judgement calls:
    `docs/es/tesoreria/terceros.md#nombre-de-un-tercero` there;
  - the six module copies of Terceros (cont, ccp, acti, inve, trans, serv)
    read and save through the Parametrización > Terceros endpoints with their own
    `opcion`; `vue/terceros/model/terceros.php` is deleted; the stricter checks
    and permissions (`r`/`w`/`u` on the module's search option, kept by the
    user's decision) are in "Copias en otros módulos" of the same doc;
  - `validateDocument` SQL injection fixed (`TerceroQuery::isDocumentTaken()`);
  - `usuarios` queries: 72 files → 20 on the allowlist, `searchUser()` deleted,
    CambioBanco on the directory. New-code guide rules 10 and 11 (en/es).
- **Financiero `main` history rewritten once** (user's choices): commits squashed
  by author + area + day (513 → 172 above `master`, 28 groups left split where
  reordering conflicted), Omar's native document management dropped from
  history with its 7 migrations kept in one commit (`87f83d05b`) so staging's
  migrations table stays in step. Tip tree identical to the unsquashed one,
  checked before pushing.
- **Composer**: the `composer.lock` content hash (hand-edited on 17 Dec) is
  refreshed; guzzle 8.8.1, pint 1.33.0, commonmark 2.11.5, phpdotenv 5.8.1 fix
  their advisories. `tecnickcom/tcpdf` still has one (fixed only in 7.x).
- Reports (local, untracked, private): commits by others since the user's last
  `CLAUDE.md` commit https://claude.ai/artifact/HDHz97UMZAxDoYW8LKEunw;
  before/after examples of the dedupe work
  https://claude.ai/artifact/KsdUy8b6J3Ts47YG7TwUQW; source data in
  `.claude/reports/` of the main checkout.

- **Later on 2026-12-26** teammates added 19 commits on top of the rewritten
  `main` (richardlo1305: Planeación reports and forms, daily cash closing, CDP
  requests; Sebastian: Almacén PAA approvals; Omar: three database-test fixes
  for the dedupe work, which our local run had skipped: double `persona` column
  in the agenda fixtures, names-first expectations, a batch insert). At the
  user's request Omar's three were squashed into one commit and `main` was
  force-pushed again (tree identical); the companions and every AMS branch were
  rebased and re-pinned.

Teammates (Omar, richardlo1305, david, Sebastian) must reset their local
Financiero `main` to `origin/main`; Omar also his AMS `feature/ica-tax` and
`feature/document-management` (his six 2026-12-24 MIPG commits on it were kept).

### 2026-12-22: operator tools and SSO sign-in

Plan: `/home/jhdg/.claude/plans/drifting-cuddling-russell.md`; design canvas
https://claude.ai/artifact/WrSfdcxHiC7DGrfYmgdhaz (private to the user).
Script runs in the admin command runner; Admin "Tenants" list and
"Funcionalidades" matrix with the CodeMirror script editor (site-merge); IDEAL.10
issuer restyle, central password recovery and Office sign-in only through
IDEAL.10 when the issuer and an `office` client are set (oauth-sso). Details in
the per-branch handoffs.

## 2. Local setup

One checkout, one environment (2026-12-30): `/home/jhdg/ideal10/ams`, with Financiero as its
submodule, is where the whole stack is developed, tested and reviewed. There are no
worktrees for the stack.

- `just dev` starts AMS and Financiero. The dev server can stay up while tests run.
- `just test`, `just test-all` and `just test-build` hold a lock, so runs queue
  (`docs/testing-and-verification.md`, "Running Tests in One Checkout").
- After switching branches run `composer install` and `npm ci` when the lock files differ,
  then the migrations.
- The dev Financiero databases of test1 to test3 have no schema yet, so its own pages answer 500.

## 3. Backups and remote cleanup

On AMS's remote there are ten `backup/<branch>-2026-12-26` branches, and on Financiero's
three (oauth-sso, parties, ica-tax): the tips before Omar's rebase of that evening. Earlier
that day, at the user's request, every older `backup/*` branch was deleted in both
repositories, on the remotes and locally. Mentions of `backup/*` branches in the
other handoffs are history: those branches no longer exist.

Also deleted on Financiero's remote: 31 branches already merged into `master`, and
`feature/parametros-planeacion` (its nine commits are in `main` inside the squash
`ff6f02dc0`). Kept: `feature/egresos` (PR #45) and `feature/gestion-caja-menor`
(PR #44), both open, and AMS `archive/ica-tax-original`.

Names and full SHAs of everything deleted are in
`.claude/reports/deleted-remote-branches-2026-12-26.tsv` of the main checkout
(untracked). A branch can be pushed again only while a local clone still has its
commits; git eventually prunes them.

Six Financiero commits pinned by older AMS commits were only kept on the remote by
those backups (11 more were already unreachable), so `git submodule update` on
those old AMS commits can fail in a fresh clone. The branch tips are not affected.

New backups are still made before rewriting a pushed branch (section 8), unless the
user says otherwise: the 2026-12-26 swap was pushed without any, at their request.
The tips it replaced: entity-portals `49ad4383`, interim-log `86706da2`,
tenant-settings `34bdcd7e`, admin-command-runner `4ac642f7`, pdf-document-restyle
`19af5529`, site-merge `203665cd`, oauth-sso `20305e64`, parties `1ae2beff`, ica-tax
`903a4274`, document-management `5b23b456`.

## 4. Staging

- Deploys of both repositories sometimes fail with `curl: (28) Failed to connect to
  vps.ideal-10.com port 443 after ~135000 ms`. The name resolves, so it is not DNS:
  the packets of that runner get no answer. Check the VPS firewall and ban lists.
- AMS: `STAGING_BRANCH` repo variable (read by `.github/workflows/deploy.yml`) =
  `feature/document-management` since 2026-12-23.
- Financiero: staging deploys `main` (Deploy Staging green on `4740fda31` before the last rewrite). It
  now runs without the companion code; the companions are tested locally.

## 5. VPS and feature-flag enablement checklist

Everything lands dark. Check command names with `php artisan list` (verified
against `app/Console/Commands` on 2026-12-21).

Environment (AMS):
- `ADMIN_COMMAND_RUNNER_ENABLED=true`, `ADMIN_COMMAND_RUNNER_USERS=<comma-separated admin ids/emails>`, optional `ADMIN_COMMAND_RUNNER_TIMEOUT` (900), `ADMIN_COMMAND_RUNNER_PHP`.
- `APP_ADMIN_DOMAINS` (comma-separated hosts for the Admin subapp; unset falls back to the config default), `APP_SITE_DOMAINS` (hosts for the public Ideal10 site).
- `IDENTITY_ISSUER_ENABLED=true` and `IDENTITY_ISSUER_URL`. When the issuer shares the app host, use a path such as `https://<app host>/accounts`, because the issuer routes `/`, `/login`, `/logout` are registered first and would otherwise shadow the app. Optional: `IDENTITY_ISSUER_PRIVATE_KEY` / `IDENTITY_ISSUER_PRIVATE_KEY_PATH`, `IDENTITY_CODE_TTL`, `IDENTITY_TOKEN_TTL`.
- Financiero side (`docs/identity.md` there): `IDENTITY_MODE=idp`, `IDENTITY_ISSUER`, `IDENTITY_CLIENT_ID`, `IDENTITY_CLIENT_SECRET`, `IDENTITY_REDIRECT_URI` (`{deployment}/identity/callback`), `IDENTITY_ENTITY_ID` (entity ULID in AMS).

Commands, in order:
1. `identity:keys` (generate the issuer key; `--force` replaces it).
2. `tenants:copy-settings` (copy tenant settings; see its `--help`).
3. `financiero:ensure-service-token` (AMS-to-Financiero service token).
4. `identity:client <entity> --product=financiero` (register the OAuth client; `--revoke` removes it; prints the values for the Financiero `IDENTITY_*` vars).
5. `identity:link-office-users <entity> [--dry-run]`.
6. `tenants:feature <feature> --tenant=<id> --on|--off` (omit the feature to list all).
7. Backfills, only after their flags are on: `treasury:backfill-agreement-ledger`, `treasury:backfill-financiero-postings`, `parties:backfill-property-owners`. Also available: `treasury:list-unposted-vouchers`, `treasury:dispatch-stalled-postings`, `treasury:repair-ledger`, `parties:sync`, `dfu:ica-tax` (ICA import; run on a copy of real data first, with `--verify`).

Flag order (per tenant, `TenantFeature`): `treasury-ledger` -> `tenant-settings` -> `pdf-document-restyle` -> `counter-restyle` -> `parties` -> `ica-tax`. What an entity's Financiero can take is read from its health, not set by hand. With `ica-tax` on, the eCollect ICA service code pays only AMS slips: pay or import (`dfu:ica-tax`) open Financiero ICA liquidations first.

Financiero roll-out note: before the module copies of Terceros reach users,
give `w`/`u` on `cont-`, `ccp-`, `inve-`, `trans-buscaterceros` to every role that
saves third parties there, or they get "No tiene permiso para esta acción."

## 6. Tests

**2026-12-28, after moving the commits between branches:** the full suite passes and the
frontend builds on entity-portals (1,339 tests), the ledger branch (1,487), tenant-settings
(1,553), pdf-document-restyle (1,620), site-merge (2,202) and document-management (2,599).
admin-command-runner, oauth-sso, parties and ica-tax were not run on their own; the tip contains
them. These runs used PHP 8.5, because the local development image is not rebuilt for 8.6
yet, and GitHub had not run the stack on 8.6 either (its runs did not start, for billing).

Financiero: full ParaTest suite passes on the
companion `feature/ica-tax` (6628 tests, on `main` `b8d88dd53`), but **every database test is skipped** locally while
no MariaDB was running (about 3400). GitHub's "Tests" workflow runs them, with a
database, on every push to `main` and to the companions: the companion
`feature/ica-tax` failed 20 of them at `3d000a2c9` (the agenda, filing, RP,
treasurer and initial-investment tests that Omar's fixes repaired); every
branch is green at the tips above. Run them
locally too once the Docker stack is up, and check the GitHub run after every
push.
`php -d memory_limit=-1 vendor/bin/paratest -p 12 --no-progress --passthru-php="'-d' 'memory_limit=-1'"`
(without the passthru the workers run out of memory). Nothing of the dedupe
work has been tried in a browser.

AMS on GitHub after the swap (2026-12-26): branches 1 to 5, ica-tax and the staging
deploy of document-management passed. Branches 6 to 8 got past the frontend build for
the first time and failed 2, 3 and 7 tests. Omar's fixes for them, until then on
`feature/ica-tax`, moved down to the lowest branch that needs them: the welcome page
path, the memory of the fatal-error fixture and the queue fix to site-merge; the
issuer test's SSR setting to oauth-sso; the tenant database rebuild to parties.

Site-merge also fixes tests that failed now and then: `DashboardTest` (the clock),
`MigrateDFUCommandTest` (table order), and, in parallel runs, `HealthCheckTest` (its
`artisan down` took every process down) and the Site's SSR tests (all processes shared
one server; each now has its own port, 13799 plus its number). Run one suite at a
time in the container: two at once would share those ports.

`PrivacyPolicyVersionTest::test_draft_edits_keep_their_whole_text_in_the_audit_log`
failed now and then on ica-tax and parties. `AuditsChanges` kept a model's columns for
the whole process, and a central model first read inside a tenant got none, so its
later changes were not logged. Fixed on site-merge.
`feature/document-management` passes inside its Deploy run; its separate "Tests" run
is always cancelled, because Deploy calls the same workflow in the same
concurrency group.

AMS: `just test-all --processes=20` on `feature/document-management`, which contains
every lower branch. Walk down the stack only if the tip fails. The visual suite and the
per-branch lists in the other handoffs are still deferred. Financiero CI's
`tests/Unit/EnvTest` forbids mentioning `App\Env` or defining `env()`; inside
the companion oauth-sso it fails on a few intermediate commits (the tip passes)
until the `App\Env` fix is squashed into the `IDENTITY_MODE` commit.

## 7. Open decisions and leftovers

Financiero:
- Not ported in the `master` rebase: the initial-investment capture redesign
  (delete button, highlight, zero deletes the row, CSF/SSF suggestion, header
  creation) and dependency scoping by `cab.idunidadej`.
- `ConsolidadoRp` annulled-RP filter; planning redirect stubs; unused legacy
  backends.
- 20 files still query `usuarios`: login, passwords, user administration,
  paginated audit reports that filter users with `LIKE`, "list every user"
  screens. `usuarios.php` and `verusuario.php` use `oci_*` and look dead.
- About 116 copies read the lock date (`dominios PERMISO_MODIFICA_DOC`)
  directly although `getFechaBlock()`, `PeriodoCerrado` and `VigenciaUsuario`
  exist.
- 41 tercero-name sites left on purpose (search filters, bank-holder names,
  212 legacy root pages); they go when those screens are rewritten.
- `tecnickcom/tcpdf` 7.x upgrade (advisory; affects every PDF).
- Confirm no consumer of `api/terceros*.php` needs integer `document_type` /
  `tax_regime` (AMS `TerceroMapper` reads text).

AMS and both:
- Financiero terceros required fields (e-mail, address, DANE department and
  municipality, regime) versus what AMS writes through `PartyWriter`.
- Office Tailwind restyle, Phase 6 rest; SSO phases 2 and 4
  ([ideal10-oauth-sso-handoff.md](ideal10-oauth-sso-handoff.md)).
- Property tax readers are not on parties yet.
- ICA (details in [ica-tax-handoff.md](ica-tax-handoff.md)): accountant approval
  of the `ContabilizacionIca` posting rules; Financiero cash desk does not read AMS
  ICA slips; Financiero ICA screens not retired; no paz y salvo certificates;
  Counter has no official-form view or e-mail verification; Office ICA preview
  sends an empty CSRF token. The Counter declaration page is to be rewritten
  ([ica-counter-declaration-rewrite.md](ica-counter-declaration-rewrite.md), planned).
- AMS `feature/document-management` replaces Financiero's deleted document
  management and is not in production yet.

## 8. Standing rules

- No AI attribution anywhere (no `Co-Authored-By` Claude, no "Generated with"
  lines, no `Claude-Session`). Human `Co-authored-by` trailers are fine.
- Conventional, focused English commits; stage AMS with `git add -A -- . ':!financiero'`.
- Always `git fetch` first; rewriting a pushed branch: backup branch first, then
  `--force-with-lease=<branch>:<old sha>`; never plain `--force`. If a remote has
  commits we don't have, stop and ask.
- PRs, merges or pushes to AMS `main`, deploys, `STAGING_BRANCH` changes, and
  deleting branches or backups each need an explicit yes from the user.
- The `usuarios` inventory tool takes one mode per run:
  `--allowlist`, then `--docs`. On a conflict, regenerate and check the allowlist
  only changes by what the commit intended; never use it to hide a new query.
- Destructive-command policy in `~/.claude/CLAUDE.md` applies (no `rm -rf`
  outside the guarded shape, no `git reset --hard`, `git clean`; a blocked
  command is a signal to stop and ask, never to retry another way).
- New 0.2 code uses English domain names; every feature is dark behind a
  per-tenant flag with a "flags off" guard test.
