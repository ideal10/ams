# Stack handoff for the next session (updated 2026-12-26)

Read this first. It indexes the per-branch handoffs instead of repeating them.
It lives on `feature/ica-tax`. `feature/document-management` (written by Omar) is
the tip of the stack and is restacked with every other branch.

## 1. The stacks

AMS (`ideal10/ams`), all based on AMS `main` `dc4912ce` (PHP 8.6, see below), each
branch contains its parent (restacked 2026-12-26, evening):

| # | Branch | Tip | Handoff |
|---|---|---|---|
| 1 | feature/entity-portals | 7425de41 | [entity-portals-handoff.md](entity-portals-handoff.md) |
| 2 | feature/treasury-transaction-interim-log | 82b844d9 | [treasury-transaction-interim-log.md](treasury-transaction-interim-log.md) |
| 3 | feature/tenant-settings | f8c71f0b | [tenant-settings-handoff.md](tenant-settings-handoff.md) |
| 4 | feature/admin-command-runner | 9c695437 | (none; see env vars below) |
| 5 | feature/pdf-document-restyle | 9574d92f | [pdf-document-restyle-handoff.md](pdf-document-restyle-handoff.md) |
| 6 | feature/ideal10-site-merge | ab565c0c | [ideal10-site-merge-handoff.md](ideal10-site-merge-handoff.md) |
| 7 | feature/ideal10-oauth-sso | c87ae88a | [ideal10-oauth-sso-handoff.md](ideal10-oauth-sso-handoff.md) |
| 8 | feature/parties | c9d6bd6d | [parties-handoff.md](parties-handoff.md) |
| 9 | feature/ica-tax | latest commit on the branch | [ica-tax-handoff.md](ica-tax-handoff.md) |
| 10 | feature/document-management (Omar) | latest commit on the branch | its own handoff on that branch |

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
- The per-branch handoffs and `ideal10-ecosystem.md` still describe the old order.

AMS `main` and `feature/entity-portals` pin Financiero `main` (`b8d88dd53`). The rest
of the stack pins the Financiero
companion `feature/ica-tax` (`152bffce5`) through one pin commit at the tip of
`feature/treasury-transaction-interim-log`; the branches above it are rebased on
top with `git rebase --update-refs` and carry no pin commits of their own.

**Restack set** (user's decision, 2026-12-26: `feature/document-management` is part
of it). Every restack covers all ten branches, from the tip down:

1. `git fetch origin`; if a remote branch has commits we don't have, stop and ask.
2. The feature branches are checked out in worktrees, where `--update-refs` cannot
   move them. Restack the local `restack/<branch>` copies instead: point each one
   at its feature branch, then rebase `restack/document-management` with
   `--update-refs` in a temporary worktree.
3. Check and push as in section 8, bottom-up. Pushing
   `feature/document-management` deploys AMS staging, and Omar must reset to it.

Ecosystem overview: [ideal10-ecosystem.md](ideal10-ecosystem.md). Grand plan
(outside the repo): `/home/jhdg/.claude/plans/3c1a11a5-900d-4bde-b70e-b2788f9929e4-drafts/plan-for-review.md`.

Financiero (`ideal10/financiero`), companion stack directly on `main` `b8d88dd53`
(`origin/main` has since moved to `3d7f97009`, one commit by richardlo1305; the
companions and the AMS pins are not rebased on it yet):

| Branch | Tip |
|---|---|
| feature/treasury-transaction-interim-log (= feature/entity-portals) | b81438b2b |
| feature/ideal10-site-merge (new) | 413e58369 |
| feature/ideal10-oauth-sso | 0c0f7a6ab |
| feature/parties | 7f1b8ffc4 |
| feature/ica-tax | 152bffce5 |

There is no staging squash commit any more (dropped 2026-12-25 at the user's
request: both stacks are to be tested locally instead). Code that companions
need and that belongs on `main` itself goes on `main` as standalone commits.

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
- The tips in both tables are the rewritten ones. When pushing: Financiero first (the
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

- Worktrees: AMS `/home/jhdg/ideal10/ams/.claude/worktrees/<branch-name>`
  (`ica-tax` is detached at the branch tip; the main checkout is on
  `feature/ica-tax`; `restack` holds the `restack/*` copies). Financiero `/home/jhdg/ideal10/financiero-worktrees/{main,
  interim-log,oauth-sso,parties,ica-tax}`. The leftovers of the 2026-12-26 work
  (`companions`, `dedupe-*`, `squash`, `stack`, AMS `restack`) were removed that
  day (`restack` was created again for the swap); their local branches (`restack/*` in AMS; `dedupe/*`, `squashed/*`,
  `rebuild/*`, `rebase/*`, `main-*` in Financiero) still exist.
- Leftover noise kept on purpose: untracked `.main-tests-check/` in the AMS
  interim-log worktree. `property-data-health` is unrelated.
- **Docker**: before 2026-12-26 the running kernel had no modules installed, so
  veth failed with "operation not supported" and no container could start. The
  machine now runs `7.3.9-1-cachyos-eac` with its modules and Docker 29.10.2
  answers. The AMS app, test database, Valkey and DNS containers start and run the
  test suite (without `ams-dns-1`, `npm ci` cannot resolve the registry). The full
  stack has not been tried yet. Next: start it with the dev wizard
  (`docker/dev/bin/dev`, `just setup|tenant|bridge|sso|financiero`, see
  `docs/local-development.md`), open `ams.localtest.me`,
  `<tenant>.ams.localtest.me` and `<tenant>.financiero.localtest.me`, run
  `docker/dev/bin/dev bridge check <tenant>`, then test both stacks.

## 3. Backups and remote cleanup

On 2026-12-26, at the user's request, every `backup/*` branch was deleted in both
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

The new `feature/entity-portals` passes its full suite locally (1333 tests) and its
frontend builds.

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

AMS: start with the full suite on `feature/document-management`, which contains
every lower branch (or on `feature/ica-tax`, the highest one with a worktree):

```
docker exec -u sail -e DB_HOST=mariadb-testing -e DB_DATABASE=testing_<wt_underscored> ams-laravel.test-1 bash -lc 'cd /app/.claude/worktrees/<wt> && php artisan migrate:fresh --seed'
docker exec -u sail -e DB_HOST=mariadb-testing -e DB_DATABASE=testing_<wt_underscored> ams-laravel.test-1 bash -lc 'cd /app/.claude/worktrees/<wt> && php artisan test --parallel --processes=$(nproc) --compact'
```

For `ica-tax`, `<wt>` = `ica-tax`, `<wt_underscored>` = `ica_tax`; for other
worktrees use their directory name with `-` replaced by `_`. Walk down the stack
only if the tip fails. Also deferred: `npm run build` and `vue-tsc` per worktree,
the visual suite, and the per-branch lists in the other handoffs. Financiero CI's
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
  sends an empty CSRF token; Counter sign-in limit commit belongs lower in the
  stack.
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
