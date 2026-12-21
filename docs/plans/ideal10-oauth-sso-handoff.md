# Handoff: central identity issuer (as of 2026-12-21: restacked onto site-merge, implemented dark, pushed, no PR, tests not run)

Read `docs/plans/ideal10-oauth-sso.md` first (design, and its "Implementation (2026-12-21)" section), then this note. The roadmap is `docs/plans/ideal10-ecosystem.md`.

## Where things are

- Stack (bottom to top): `feature/treasury-transaction-interim-log` -> `feature/entity-portals` -> `feature/tenant-settings` -> `feature/admin-command-runner` -> `feature/pdf-document-restyle` -> `feature/ideal10-site-merge` -> **`feature/ideal10-oauth-sso`** -> `feature/parties` -> `feature/ica-tax`.
- AMS worktree `.claude/worktrees/ideal10-oauth-sso` (own `vendor`, `node_modules`, `.env`, copied with `cp -a`; never symlink vendor). Pushed with `--force-with-lease`; no PR.
- Backup: `backup/ideal10-oauth-sso-pre-restack-2026-12-21` (pushed) = the pre-restack tip `b3c27f93` (four plan-only commits on the old site-merge `f374dd86`).
- Financiero companion `feature/ideal10-oauth-sso`: tip `6ecb4490c`, on `main` `df4ab5f05` via the interim-log/entity-portals companion `cdf9f508a`. Worktree `/home/jhdg/ideal10/financiero-worktrees/oauth-sso`. Fast-forward push, so no backup was needed. The AMS `financiero` submodule pointer was not moved.

## What was done

Restack: `git rebase --onto 4a049de4 f374dd86`. The four commits only touch `docs/plans/ideal10-oauth-sso.md`, so they replayed cleanly and no lower-stack change could be dropped.

AMS commits (by subject):
- `feat(identity): add central identity accounts and OAuth client tables`: migration `2026_12_21_130000_create_identity_issuer_tables`, models `IdentityAccount`, `IdentityMembership`, `OAuthClient`, `OAuthAuthorizationCode`, `OAuthAccessToken` (central connection), factories, morph aliases, the `identity` session guard.
- `feat(identity): serve a central OpenID Connect issuer behind IDENTITY_ISSUER_ENABLED`: `config/identity.php`, `app/Services/Identity` (`IssuerSettings`, `Jwt`, `SigningKey`, `IdentityClaims`, `TokenIssuer`), `app/Http/Controllers/Identity` (discovery/JWKS, authorize, token, userinfo, end session, sign-in), `routes/identity/{api,web}.php`, Blade views `resources/views/identity`, the registration in `bootstrap/app.php`, and the tests.
- `feat(identity): register clients, keys and Office user links from the console`: `identity:keys`, `identity:client`, `identity:link-office-users`, and their tests.
- `docs: describe the identity issuer settings`: `docs/deployment.md`, `docs/es/despliegue.md`, `.env.example`.
- Docs: the plan, the roadmap (companion sha, stack row, log entry) and this note.

Financiero commits (`feature/ideal10-oauth-sso`):
- `feat(identity): link AMS subjects to local users in idp mode`: `UserDirectory::byEmail()`, `SubjectLinks` and `DatabaseSubjectLinks` (table `identity_subjects`, migration `2026_12_21_000090`), and `SubjectLinkedUserDirectory`. `Identity::users()` no longer throws in idp mode.
- `feat(identity): sign in through the central AMS issuer under IDENTITY_MODE=idp`: `App\Identity\Oidc` (`OidcClientConfig`, `IssuerClient`, `IdTokenVerifier`, `RsaJwk`, `OidcSignIn`), `IdentityProviderController` (`identity/login`, `identity/callback`), the login page button and error, and logout through the issuer.
- `docs(identity): describe sign-in through AMS and keep App\Identity in app/`.

## Flags off (what deploying this branch changes)

With `IDENTITY_ISSUER_ENABLED` unset (the default) and Financiero on `IDENTITY_MODE=legacy` (the default):
- no `identity.*` route is registered on AMS, so `/.well-known/openid-configuration`, `/oauth/*` and the sign-in page answer 404 as on main;
- AMS sends nothing new to Financiero or anywhere else (the issuer never makes outbound calls anyway);
- Financiero's `identity/login` and `identity/callback` answer 404 and the login page looks as before; logout goes to `auth/login` as before.
- Covered by `tests/Admin/Feature/Identity/IdentityIssuerFlagsOffTest` (routes absent, URLs 404, `Http::fake()` + `preventStrayRequests()` with nothing sent).
- What changes anyway: the additive central migration (five empty tables) and Financiero's additive `identity_subjects` table. The three `identity:*` artisan commands exist, but nothing calls them.

## Judgement calls

- **No package.** The plan named Passport or `league/oauth2-server`, but neither is installed, and adding one needs approval and an online `composer update`. The issuer only needs the code flow, so it is built on Laravel primitives with ext-openssl for RS256 on both sides.
- **Dark by config, not Pennant.** The issuer is central and has no tenant scope. The per-entity switch is an OAuth client existing for the entity, plus Financiero's `IDENTITY_MODE`.
- **Folders:** models in `app/Models`, services in `app/Services/Identity`, controllers in `app/Http/Controllers/Identity`, routes in `routes/identity`. No new base folder.
- **Opaque access tokens** (hashed) instead of JWT access tokens: only the userinfo endpoint consumes them. There are no refresh tokens; products keep their own session.
- **Blade sign-in page**, self-contained CSS. The issuer needs no Vite bundle or Inertia, and nothing has to be built before it works.
- **Two route groups:** `api` (discovery, JWKS, token, userinfo: no session or CSRF) and `web` (sign-in, authorize, logout). Both are bound to the issuer host and prefix and are registered before every other host route, so they win over the apex redirects and the Counter.
- **Office users are linked up front** (`identity:link-office-users`) instead of on first sign-in, because the central issuer cannot read tenant databases per request. The command copies the Office bcrypt hash through the query builder, since the `hashed` cast would refuse a hash made with other rounds. Office emails are unverified, so linked accounts get `email_verified: false`. Financiero does not require `email_verified` because only operators create accounts (no self sign-up).
- **Financiero matches by email once**, then trusts only the stored link (`identity_subjects`). This keeps an account from moving when an email changes. If there is no match or more than one active match, the sign-in is refused (no auto-provisioning).
- **Financiero keeps the password form** in idp mode during the rollout (plan phase 3), with "Ingresar con IDEAL.10" above it.
- **Financiero session:** the callback calls `LoginModel::sessionLogin()`, as the password login does, instead of rewriting phase 2. Three lines were added to the legacy `LoginController::login()` to show the button and the error.
- **`App\Identity` stays in Financiero's `app/`** (the open question in the grand plan). It is technical kernel like `App\Users`, while `modules/` holds business domains (Financiero `docs/architecture.md`). This is recorded in its `docs/identity.md`.
- **Financiero test changes:** `IdentityTest::test_idp_mode_is_refused_until_it_has_a_user_store` was removed because idp mode now builds a directory, which needs a database. `SubjectLinkedUserDirectoryTest` covers the new behaviour, and the anonymous fake became `InMemoryUserDirectory`.
- `GenerateIdentityIssuerKeyCommandTest` writes keys into new directories under the system temp dir and leaves them there. Deleting them would need a recursive delete in test code, which the user's destructive-command policy forbids.
- Pint also reordered the existing imports of `config/auth.php`.

## Deferred (not run; the user deferred all test runs)

Only `php -l`, pint (AMS in the container; Financiero with AMS's pint binary and Financiero's `pint.json`) and commitlint (AMS) ran.

AMS, in this worktree's own database. After a server restart, or if `testing_ideal10_oauth_sso` does not exist, first run `php artisan migrate:fresh --seed --no-interaction --force --env=testing` with the same `-e` flags.
- Focused: `docker exec -u sail -e DB_HOST=mariadb-testing -e DB_DATABASE=testing_ideal10_oauth_sso ams-laravel.test-1 bash -lc 'cd /var/www/html/.claude/worktrees/ideal10-oauth-sso && php artisan test --parallel --processes=$(nproc) --compact --filter="Identity|LinkOfficeUsersToIdentityAccountsTest|MorphMapTest|SiteMergeFlagsOffTest"'`
- Full: the same command without `--filter`.

Financiero, in `/home/jhdg/ideal10/financiero-worktrees/oauth-sso` (needs `composer install` or a copied `vendor`; `TEST_DB_*` enables the database test):
- `vendor/bin/phpunit tests/Unit/Identity` (the new `Oidc/` tests, `SubjectLinkedUserDirectoryTest`, `IdentityTest`, `LegacyUserDirectoryDatabaseTest::test_an_email_finds_the_one_active_user_with_it`, `UserTableGuardTest`)
- `vendor/bin/phpunit tests/Unit/Http/Routing` (the two new routes against the legacy routing fixture)
- then the full suite (`composer test`).

Manual end-to-end (never done): enable the issuer locally (`IDENTITY_ISSUER_ENABLED=true`, `IDENTITY_ISSUER_URL=http://accounts.localhost`, `php artisan identity:keys`), then run `identity:client` and `identity:link-office-users` for the dev entity. Set Financiero's `IDENTITY_*` values and `IDENTITY_MODE=idp`, then sign in and out through "Ingresar con IDEAL.10". Financiero must be able to reach the issuer URL from its container: discovery, token and JWKS are server-to-server calls.

## Next steps

1. Run the deferred tests above and fix what fails.
2. Run the manual end-to-end check with the local Financiero container.
3. Admin screens for OAuth clients and identity accounts (console only today), and a way for people to reset a central password (there is no password reset flow yet).
4. Plan phase 3 rollout: Cubarral (`alcaldia`, `servicios_publicos`) first. Then back-channel logout, key rotation with two published keys, and phase 2 (Office/Admin as relying parties) if wanted.
