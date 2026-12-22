# Stack handoff for the next session (2026-12-21, updated 2026-12-22)

Read this first. It indexes the per-branch handoffs instead of repeating them.
The stack tip is `feature/ica-tax`; this file lives there.

## 1. The stacks

AMS (`ideal10/ams`), all based on AMS `main` dcc16c1c, each branch contains its parent, local == origin (audited 2026-12-21):

| # | Branch | Tip | Handoff |
|---|---|---|---|
| 1 | feature/treasury-transaction-interim-log | ed74a44a | [treasury-transaction-interim-log.md](treasury-transaction-interim-log.md) |
| 2 | feature/entity-portals | c2c306fb | [entity-portals-handoff.md](entity-portals-handoff.md) |
| 3 | feature/tenant-settings | 345e8d2f | [tenant-settings-handoff.md](tenant-settings-handoff.md) |
| 4 | feature/admin-command-runner | d8214eb5 | (none; see env vars below) |
| 5 | feature/pdf-document-restyle | 1fa10107 | [pdf-document-restyle-handoff.md](pdf-document-restyle-handoff.md) |
| 6 | feature/ideal10-site-merge | dd5b4925 | [ideal10-site-merge-handoff.md](ideal10-site-merge-handoff.md) |
| 7 | feature/ideal10-oauth-sso | 7fe4724d | [ideal10-oauth-sso-handoff.md](ideal10-oauth-sso-handoff.md) |
| 8 | feature/parties | a3620f4c | [parties-handoff.md](parties-handoff.md) |
| 9 | feature/ica-tax | latest commit on the branch | [ica-tax-handoff.md](ica-tax-handoff.md) |

Ecosystem overview: [ideal10-ecosystem.md](ideal10-ecosystem.md). Grand plan (outside the repo): `/home/jhdg/.claude/plans/3c1a11a5-900d-4bde-b70e-b2788f9929e4-drafts/plan-for-review.md`.

Financiero (`ideal10/financiero`), companion stack based on `df4ab5f05`:

| Branch | Tip |
|---|---|
| feature/treasury-transaction-interim-log (= feature/entity-portals) | de94da67f |
| feature/ideal10-oauth-sso | 2d9181f3b |
| feature/parties | 2ee6c2dad |
| feature/ica-tax | b201d0d71 |

Each contains its parent and is based on `df4ab5f05`.

### 2026-12-22: operator tools and SSO sign-in

Plan: `/home/jhdg/.claude/plans/drifting-cuddling-russell.md`; approved design canvas: https://claude.ai/artifact/WrSfdcxHiC7DGrfYmgdhaz (private to the user).

- `feature/admin-command-runner`: a third kind, "script" (one artisan command per line, one run, one password, stops at the first failing line; `AdminCommandRunner::scriptLines/validateScript/commandHelp`).
- `feature/ideal10-site-merge`: Admin "Tenants" list (Entidades) and "Funcionalidades" tenant × feature matrix (Sistema, permission section `tenant-features`), both switching flags through `App\Services\TenantFeatureSwitcher` (also used by `tenants:feature`); CodeMirror 6 script editor with autocomplete, hover help, unknown-command check and an insert panel for tenant ids, entity slugs, features and templates. `TenantFeature::requires()/recommends()` feed the matrix warnings (filled on parties and ica-tax).
- `feature/ideal10-oauth-sso` (AMS): issuer pages restyled in the Site look (`resources/css/identity.css`); central password recovery (`identity.password.*`, own token table; no password set → link after the e-mail only, password set → current password first); Office signs in only through IDEAL.10 when the issuer is on and the entity has an `office` OAuth client (`identity:client <entity> --product=office`), password login refused, code redeemed in-process. Admin and Counter keep their own sign-in. No break-glass fallback (user's decision).
- `feature/ideal10-oauth-sso` (Financiero): with `IDENTITY_MODE=idp` only the styled "Ingresar con IDEAL.10" page shows and `loginUser` answers 403.
- Open questions from this work: the confirm step reveals that an account with a password exists (as designed); issuer models are excluded from audit logging until Admin screens manage them; `tenants:feature` still stores forced-off features; the Tenants list has no database-migrated column. Worktrees: `/home/jhdg/ideal10/financiero-worktrees/{main,interim-log,oauth-sso,parties,ica-tax}`, all clean. The checkout at `/home/jhdg/ideal10/ams/financiero` is the submodule: do not switch it.

Worktree state: AMS worktrees are at `/home/jhdg/ideal10/ams/.claude/worktrees/<name>`. Two show local noise that was left alone on purpose: `treasury-transaction-interim-log` has an untracked `.main-tests-check/`, and `ideal10-oauth-sso` has a modified `financiero` submodule pointer (so does the main checkout). `property-data-health` is an unrelated worktree (clean).

## 2. Backups (never delete)

AMS `origin/backup/*`: `*-pre-operator-tools-2026-12-22` for admin-command-runner, pdf-document-restyle, ideal10-site-merge, ideal10-oauth-sso, parties, ica-tax; `*-pre-main-rebase-2026-12-21` for admin-command-runner, entity-portals, ideal10-oauth-sso, ideal10-site-merge, parties, pdf-document-restyle, tenant-settings, treasury-transaction-interim-log; `*-pre-restack-2026-12-21` for ica-tax (96c7f08e), ideal10-oauth-sso, ideal10-site-merge, pdf-document-restyle, tenant-settings; `entity-portals-pre-restack-20261217` (plus `-2`, `-3`, `-20261220`); `treasury-transaction-interim-log-pre-restack-20261217`.

Financiero `origin/backup/*`: `main-pre-rebase-2026-12-21`, `main-pre-ica-squash-2026-12-21`, `ideal10-oauth-sso-pre-operator-tools-2026-12-22`, `parties-pre-operator-tools-2026-12-22`, `ica-tax-pre-operator-tools-2026-12-22`, `entity-portals-pre-restack-20261217`, `ideal10-oauth-sso-pre-rebase-20261217`, `ideal10-oauth-sso-pre-restack-2026-12-21`, `ideal10-oauth-sso-pre-restack2-2026-12-21`, `treasury-transaction-interim-log-pre-rebase-20261217`, `treasury-transaction-interim-log-pre-restack-2026-12-21`, `treasury-transaction-interim-log-pre-restack2-2026-12-21`.

## 3. Staging

- AMS: `STAGING_BRANCH` repo variable (read by `.github/workflows/deploy.yml`) = `feature/parties`. `feature/ica-tax` is now the stack tip; whether to move staging to it is the user's decision (not changed).
- Financiero: staging deploys `main`. Shape: `df4ab5f05` + ONE squash commit of the companion stack + teammates' commits replayed on top. Never base companion branches on the squash.
  - Rebuilt 2026-12-21 (user's request): squash `e1ab1058b` (tree == `feature/ica-tax` `442a00e64`) with 64 teammate commits (Omar Gutierrez 50, richardlo1305 14) replayed unchanged on top; tip `2fbac875b`; Tests, Commit Lint and Deploy Staging green. Backup `backup/main-pre-ica-squash-2026-12-21` (old tip `c5be5669d`). Teammates must reset their local `main` to `origin/main`.
  - How to refresh it: backup branch; `git commit-tree <companion tip>^{tree} -p df4ab5f05 -F <msg>`; `git rebase --onto <new squash> <old squash> <current origin/main>`; check `git range-diff` and that `git diff <old main> <new main>` equals `git diff <old squash> <companion tip>`; push `--force-with-lease=main:<current tip>`. Only with the user's yes.
  - Pending (2026-12-22): the companions moved (oauth-sso `2d9181f3b`, parties `2ee6c2dad`, ica-tax `b201d0d71`), so the squash is behind the SSO sign-in changes until refreshed. Financiero `master` (`7b62e6d57`) has 12 hotfix commits (PRs #50-#55) that `main` lacks; rebasing `main` onto it is the user's decision.

## 4. VPS and feature-flag enablement checklist

Everything lands dark. Check command names with `php artisan list` (verified against `app/Console/Commands` on 2026-12-21).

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

## 5. Deferred tests (nothing has been run locally; the user deferred them)

Run on 2026-12-22 (ParaTest, after `npm ci` and `APP_SITE_DOMAINS=localhost npm run build` in the worktree, which tests need for the Vite manifest): the runner, tenant feature and matrix tests pass on admin-command-runner, site-merge, parties and ica-tax; SSO focused tests pass on oauth-sso. On `ica-tax`, ICA's own tests (first run) fail 13 of 119: all of `MigrateDfuIcaTaxCommandTest`, five `IcaTaxPortalTest` cases (Counter flash errors come back null), `IcaStaffFilingControllerTest::test_the_pages_load_and_the_navigation_lists_ica`, `IcaTaxpayerRegistrationTest::test_without_the_main_line_registration_is_blocked_before_calling_financiero`. Not investigated yet.

Start with the full suite on `feature/ica-tax`, which contains every lower branch:

```
docker exec -u sail -e DB_HOST=mariadb-testing -e DB_DATABASE=testing_<wt_underscored> ams-laravel.test-1 bash -lc 'cd /var/www/html/.claude/worktrees/<wt> && php artisan migrate:fresh --seed'
docker exec -u sail -e DB_HOST=mariadb-testing -e DB_DATABASE=testing_<wt_underscored> ams-laravel.test-1 bash -lc 'cd /var/www/html/.claude/worktrees/<wt> && php artisan test --parallel --processes=$(nproc) --compact'
```

For `ica-tax`, `<wt>` = `ica-tax`, `<wt_underscored>` = `ica_tax`; for the other worktrees use their directory name with `-` replaced by `_` (the base database needs `migrate:fresh --seed` first). Then walk down the stack (parties, ideal10_oauth_sso, ...) only if the tip fails.

Also deferred: `npm run build` and `vue-tsc` per worktree; the visual suite; the ICA-specific test lists in [ica-tax-handoff.md](ica-tax-handoff.md) and the per-branch lists in the other handoffs. AMS CI stops at "Build frontend assets" on missing Wayfinder `@/routes/site/*` modules from the site-merge layer (also fails on parties and oauth-sso), so CI PHPUnit has not run on the upper branches; the fix belongs on `feature/ideal10-site-merge`. Financiero CI (GitHub Actions "Tests") runs PHPUnit on every push and is green on `feature/ica-tax`; note its `tests/Unit/EnvTest` forbids mentioning `App\Env` or defining `env()`.

## 6. Open decisions

- Financiero terceros required fields (e-mail, address, DANE department and municipality, regime) versus what AMS writes through `PartyWriter`.
- Office Tailwind restyle, Phase 6 rest.
- SSO phases 2 and 4 ([ideal10-oauth-sso-handoff.md](ideal10-oauth-sso-handoff.md)).
- AMS main's `financiero` submodule pointer now that PR #43 merged (the main checkout shows it modified; left alone; stack branches keep pin `e1eaf6e6e`).
- Property tax readers are not on parties yet.
- ICA (details in [ica-tax-handoff.md](ica-tax-handoff.md)): accountant approval of the `ContabilizacionIca` posting rules (including P11 without a budget line); Financiero cash desk does not read AMS ICA slips; Financiero ICA screens not retired; no paz y salvo certificates; Counter has no official-form view or e-mail verification; Office ICA preview sends an empty CSRF token; Counter sign-in limit commit 41079264 belongs lower in the stack (Counter branch).
- Refreshing the Financiero staging squash with the 2026-12-22 companions, rebasing Financiero `main` onto the new `master` hotfixes (section 3), and whether to move AMS staging to `feature/ica-tax`.

## 7. Standing rules

- No AI attribution anywhere (no `Co-Authored-By` Claude, no "Generated with" lines, no `Claude-Session`). Audit 2026-12-21: none found in commits since 2026-12-20 on either repo (the only co-author trailers are a human teammate on Financiero main).
- Conventional, focused English commits; stage AMS with `git add -A -- . ':!financiero'`.
- Rewriting a pushed branch: backup branch first, then `--force-with-lease=<branch>:<old sha>`; never plain `--force`.
- PRs, merges into main, deploys, `STAGING_BRANCH` changes, and deleting branches each need an explicit yes from the user.
- Destructive-command policy in `~/.claude/CLAUDE.md` applies (no `rm -rf` outside the guarded shape, no `git reset --hard`, `git clean`).
- New 0.2 code uses English domain names; every feature is dark behind a per-tenant flag with a "flags off" guard test.
