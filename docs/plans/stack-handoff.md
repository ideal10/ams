# Stack handoff for the next session (2026-12-21)

Read this first. It indexes the per-branch handoffs instead of repeating them.
The stack tip is `feature/ica-tax`; this file lives there.

## 1. The stacks

AMS (`ideal10/ams`), all based on AMS `main` dcc16c1c, each branch contains its parent, local == origin (audited 2026-12-21):

| # | Branch | Tip | Handoff |
|---|---|---|---|
| 1 | feature/treasury-transaction-interim-log | ed74a44a | [treasury-transaction-interim-log.md](treasury-transaction-interim-log.md) |
| 2 | feature/entity-portals | c2c306fb | [entity-portals-handoff.md](entity-portals-handoff.md) |
| 3 | feature/tenant-settings | 345e8d2f | [tenant-settings-handoff.md](tenant-settings-handoff.md) |
| 4 | feature/admin-command-runner | 9b28e1c0 | (none; see env vars below) |
| 5 | feature/pdf-document-restyle | de57eda0 | [pdf-document-restyle-handoff.md](pdf-document-restyle-handoff.md) |
| 6 | feature/ideal10-site-merge | 917a6589 | [ideal10-site-merge-handoff.md](ideal10-site-merge-handoff.md) |
| 7 | feature/ideal10-oauth-sso | 5af4c6f3 | [ideal10-oauth-sso-handoff.md](ideal10-oauth-sso-handoff.md) |
| 8 | feature/parties | 496f20cb | [parties-handoff.md](parties-handoff.md) |
| 9 | feature/ica-tax | tip = the commit that adds this file (was f7aa408b) | [ica-tax-handoff.md](ica-tax-handoff.md) |

Ecosystem overview: [ideal10-ecosystem.md](ideal10-ecosystem.md). Grand plan (outside the repo): `/home/jhdg/.claude/plans/3c1a11a5-900d-4bde-b70e-b2788f9929e4-drafts/plan-for-review.md`.

Financiero (`ideal10/financiero`), companion stack based on `df4ab5f05`:

| Branch | Tip |
|---|---|
| feature/treasury-transaction-interim-log (= feature/entity-portals) | de94da67f |
| feature/ideal10-oauth-sso | ac1c23543 |
| feature/parties | 60e7f800b |
| feature/ica-tax | 442a00e64 (CI Tests green) |

Each contains its parent and is 26 commits over `df4ab5f05` at the tip. Worktrees: `/home/jhdg/ideal10/financiero-worktrees/{main,interim-log,oauth-sso,parties,ica-tax}`, all clean. The checkout at `/home/jhdg/ideal10/ams/financiero` is the submodule: do not switch it.

Worktree state: AMS worktrees are at `/home/jhdg/ideal10/ams/.claude/worktrees/<name>`. Two show local noise that was left alone on purpose: `treasury-transaction-interim-log` has an untracked `.main-tests-check/`, and `ideal10-oauth-sso` has a modified `financiero` submodule pointer (so does the main checkout). `property-data-health` is an unrelated worktree (clean).

## 2. Backups (never delete)

AMS `origin/backup/*`: `*-pre-main-rebase-2026-12-21` for admin-command-runner, entity-portals, ideal10-oauth-sso, ideal10-site-merge, parties, pdf-document-restyle, tenant-settings, treasury-transaction-interim-log; `*-pre-restack-2026-12-21` for ica-tax (96c7f08e), ideal10-oauth-sso, ideal10-site-merge, pdf-document-restyle, tenant-settings; `entity-portals-pre-restack-20261217` (plus `-2`, `-3`, `-20261220`); `treasury-transaction-interim-log-pre-restack-20261217`.

Financiero `origin/backup/*`: `main-pre-rebase-2026-12-21`, `entity-portals-pre-restack-20261217`, `ideal10-oauth-sso-pre-rebase-20261217`, `ideal10-oauth-sso-pre-restack-2026-12-21`, `ideal10-oauth-sso-pre-restack2-2026-12-21`, `treasury-transaction-interim-log-pre-rebase-20261217`, `treasury-transaction-interim-log-pre-restack-2026-12-21`, `treasury-transaction-interim-log-pre-restack2-2026-12-21`.

## 3. Staging

- AMS: `STAGING_BRANCH` repo variable (read by `.github/workflows/deploy.yml`) = `feature/parties`. `feature/ica-tax` is now the stack tip; whether to move staging to it is the user's decision (not changed).
- Financiero: staging deploys `main`. Intended shape: `df4ab5f05` + exactly ONE squash commit whose tree equals the companion tip. State on 2026-12-21 does NOT match:
  - `origin/main` = `694592236`: `df4ab5f05` + squash `bdd274ba4` + four commits by a teammate (Omar Gutierrez: `84cdeb8dc`, `bbfd76b56`, `99caef958`, `694592236`, income menu and property tax income screens moved to the new interface, plus two test fixes).
  - The squash `bdd274ba4` has tree `a5a199ed1`; it is behind `feature/parties` (5 files, 880 lines) and so behind `feature/ica-tax`. Staging therefore does not yet have ICA or the latest parties work.
  - The refresh was NOT done because pushing it would discard the teammate's commits. Options: (a) add a second squash commit on top of `694592236` holding only the diff `bdd274ba4..origin/feature/ica-tax` (fast-forward, no force; breaks "exactly one squash" but is safe); (b) rebuild: rebase the teammate commits onto a new single squash, push with `--force-with-lease=main:694592236` after a backup branch, after telling the teammate. Get the user's yes first. Never base companion branches on the squash.
  - The local `financiero-worktrees/main` is still at `bdd274ba4`; run `git fetch` there.

## 4. VPS and feature-flag enablement checklist

Everything lands dark. Check command names with `php artisan list` (verified against `app/Console/Commands` on 2026-12-21).

Environment (AMS):
- `ADMIN_COMMAND_RUNNER_ENABLED=true`, `ADMIN_COMMAND_RUNNER_USERS=<comma-separated admin ids/emails>`, optional `ADMIN_COMMAND_RUNNER_TIMEOUT` (900), `ADMIN_COMMAND_RUNNER_PHP`.
- `APP_ADMIN_DOMAINS` (comma-separated hosts for the Admin subapp; unset falls back to the config default), `APP_SITE_DOMAINS` (hosts for the public Ideal10 site).
- `IDENTITY_ISSUER_ENABLED=true` and `IDENTITY_ISSUER_URL`. When the issuer shares the app host, use a path such as `https://<app host>/cuentas`, because the issuer routes `/`, `/login`, `/logout` are registered first and would otherwise shadow the app. Optional: `IDENTITY_ISSUER_PRIVATE_KEY` / `IDENTITY_ISSUER_PRIVATE_KEY_PATH`, `IDENTITY_CODE_TTL`, `IDENTITY_TOKEN_TTL`.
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
- Staging squash on Financiero main (section 3) and whether to move AMS staging to `feature/ica-tax`.

## 7. Standing rules

- No AI attribution anywhere (no `Co-Authored-By` Claude, no "Generated with" lines, no `Claude-Session`). Audit 2026-12-21: none found in commits since 2026-12-20 on either repo (the only co-author trailers are a human teammate on Financiero main).
- Conventional, focused English commits; stage AMS with `git add -A -- . ':!financiero'`.
- Rewriting a pushed branch: backup branch first, then `--force-with-lease=<branch>:<old sha>`; never plain `--force`.
- PRs, merges into main, deploys, `STAGING_BRANCH` changes, and deleting branches each need an explicit yes from the user.
- Destructive-command policy in `~/.claude/CLAUDE.md` applies (no `rm -rf` outside the guarded shape, no `git reset --hard`, `git clean`).
- New 0.2 code uses English domain names; every feature is dark behind a per-tenant flag with a "flags off" guard test.
