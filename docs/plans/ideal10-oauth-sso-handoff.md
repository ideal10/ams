# Handoff: central identity issuer (as of 2026-12-28: Office signs in through IDEAL.10, central password recovery, IDEAL.10-only Financiero login; dark, no PR yet)

Read `docs/plans/ideal10-oauth-sso.md` first (design, and its "Implementation (2026-12-21)" section), then this note. The roadmap is `docs/plans/ideal10-ecosystem.md`.

## Where things are

- This branch sits on `feature/ideal10-site-merge` and below `feature/parties`. The order of the stack is in `docs/plans/ideal10-ecosystem.md`, "Landing order"; the current tips, pins and backups are in `docs/plans/stack-handoff.md` (on `feature/ica-tax`). Tips, base commits, push states and `backup/*` names below are history: those hashes were rewritten by later restacks and the backups named here were deleted on 2026-12-26.
- AMS worktree `.claude/worktrees/ideal10-oauth-sso` (own `vendor`, `node_modules`, `.env`, copied with `cp -a`; never symlink vendor). Pushed with `--force-with-lease`; no PR.
- Backup: `backup/ideal10-oauth-sso-pre-restack-2026-12-21` (pushed) = the pre-restack tip `b3c27f93` (four plan-only commits on the old site-merge `f374dd86`).
- **2026-12-26:** the Financiero companion is stacked on the new `feature/ideal10-site-merge` there, no longer directly on entity-portals'. Current tips: `stack-handoff.md` on `feature/ica-tax`. The next line is history.
- Financiero companion `feature/ideal10-oauth-sso`: tip `2d9181f3b` (2026-12-22, local; last pushed `ac1c23543`), on `main` `df4ab5f05` via the interim-log/entity-portals companion `cdf9f508a`. Worktree `/home/jhdg/ideal10/financiero-worktrees/oauth-sso`. Fast-forward push, so no backup was needed. The AMS `financiero` submodule pointer was not moved.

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

## 2026-12-22: Office SSO, password recovery, IDEAL.10-only Financiero login

Decided by the user: SSO replaces only Office's sign-in (Admin and Counter keep theirs); "SSO on" for an entity's Office is the issuer enabled plus an `office` OAuth client for the entity (no new flag); no break-glass fallback; Financiero in `IDENTITY_MODE=idp` hides its password form entirely.

AMS commits:
- `refactor(identity): share the authorization code checks outside the token endpoint`: `App\Services\Identity\AuthorizationCodeGrant` (+ `InvalidGrant`), used by `TokenController`.
- `feat(identity): restyle the issuer pages and recover central passwords by mail`: Vite entry `resources/css/identity.css` (Tailwind + `ideal10/components.css`, added to `vite.config.ts`), split layout (emerald-50 brand panel, card), the sign-in page names the client it continues to (`OAuthClient::productLabel()`), "¿Olvidó su contraseña?". Recovery: `PasswordRecoveryController`, `NewPasswordController`, routes `identity.password.*` (`password/forgot`, `password/confirm`, `password/sent`, `password/reset/{token}`), broker `identity_accounts` on its own table `identity_password_reset_tokens` (migration `2026_12_22_100000`), `IdentityAccount` is `Notifiable`, `IdentityResetPassword` notification, `ResetPasswordMail` generalized to any `CanResetPassword` (subject and template are parameters; Admin keeps the defaults), mail views `mail/identity-reset-password(-text)`.
- `feat(office): sign in through IDEAL.10 when the entity has an Office client`: `OfficeIdentityClient`, `App\Office\Http\Controllers\Auth\IdentitySignInController` (`office.sso.redirect`, `office.sso.callback`), the login GET renders `auth/IdentitySignIn` (Vue, `tw:` utilities) and the POST refuses passwords, logout also ends the issuer session, `identity:client --product=office`.
- `test(identity): list the issuer models in audit coverage and fix a role assertion`.
- `docs: ...` (deployment docs, this note, the plan).

Recovery rules: an active account without a password gets the link after its email; one with a password confirms it first (`Hash::check`, five wrong tries a minute per email and IP); an unknown or inactive email gets the same "Revise su correo" page and nothing is sent; `throttle:6,1` on the forgot and reset posts. The reset sets a password of at least 8 characters, marks the email verified (the link proves it) and signs the account in. Note: the confirm step itself tells someone who types an address that an account with a password exists; that is the approved design, see open questions.

Office: decisions.
- **Token exchange in process.** The issuer runs in the same app, so the callback redeems the code through `AuthorizationCodeGrant` (the token endpoint's exact checks) and verifies the ID token with `SigningKey` (iss, aud, exp, nonce) instead of an HTTP call to its own token URL. Nothing depends on the container reaching its public issuer host.
- **No Office client secret is stored or used.** `identity:client --product=office` still creates the hashed secret column value but never prints it; Office never authenticates with it (it is the issuer). If Office ever runs apart from the issuer, add HTTP exchange plus an encrypted stored secret.
- PKCE S256, `state` and `nonce` are kept in the Office session (`office.identity_sign_in`, one use). The redirect URI is `route('office.sso.callback')` on the request host; the registered default is `{Entity::officeUrl()}/sso/callback`, so an entity reached on another host needs `--redirect-uri`.
- The membership for the entity names the Office user (`office_user_id`); no membership, an inactive one or no linked Office user refuses with a message. Run `identity:link-office-users` before switching an entity on.
- Logout: local logout, then `Inertia::location()` to the issuer's `oauth/logout` with `client_id` and `post_logout_redirect_uri={office}/login` (registered by `identity:client`).
- `EmbedLoginController` (Financiero's embed tokens) is unchanged and still works with SSO on.

How to enable Office SSO for an entity: issuer on (`IDENTITY_ISSUER_ENABLED`, `IDENTITY_ISSUER_URL`, key), `php artisan identity:link-office-users {entity}`, then `php artisan identity:client {entity} --product=office`. People without a central password use "¿Olvidó su contraseña?" on the issuer. To switch back: `identity:client {entity} --product=office --revoke`.

Financiero commits (`feature/ideal10-oauth-sso`): `feat(identity): sign in only through IDEAL.10 under IDENTITY_MODE=idp` (`Vistas/Auth/login-idp.php`, `IdentityConfig::acceptsPasswordLogin()` and `forgotPasswordUrl()`, `LoginController::loginUser()` answers 403 with the JSON `login.js` shows) and `docs(identity): ...`. The handoff's earlier "Financiero keeps the password form in idp mode" no longer holds.

Also fixed on the way: `identity:client` had `{financiero URL}` inside its option help, which Laravel's signature parser reads as an argument, so the command could not be built at all (it surfaced once the tests ran).

Tests (2026-12-22):
- AMS focused: `php artisan test --compact tests/Admin/Feature/Identity tests/Office/Feature/OfficeIdentitySignInTest.php tests/Office/Feature/LinkOfficeUsersToIdentityAccountsTest.php tests/Office/Feature/Audit/AuditCoverageTest.php` in `testing_oauth_sso`: all pass except the two `IdentityIssuerFlagsOffTest` cases, whose 404 page needs a Vite build.
- AMS full suite (parallel): every remaining failure is a page render that needs `public/build/manifest.json`. This worktree has no build, and `npm run build` cannot run because its `node_modules` lacks `@tailwindcss/vite` (stale install; `npm ci` would fix it). The issuer tests call `withoutVite()` (after resolving tenancy, whose `ViteBundler` rebinds Vite on first resolution).
- Financiero: `vendor/bin/paratest` (after `composer install` in the worktree): 3990 tests, no failures, 2 warnings, 1833 skipped (no `TEST_DB_*` database).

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
- ~~**Financiero keeps the password form** in idp mode during the rollout.~~ Superseded 2026-12-22: idp mode shows only the IDEAL.10 screen and refuses passwords.
- **Financiero session:** the callback calls `LoginModel::sessionLogin()`, as the password login does, instead of rewriting phase 2. Three lines were added to the legacy `LoginController::login()` to show the button and the error.
- **`App\Identity` stays in Financiero's `app/`** (the open question in the grand plan). It is technical kernel like `App\Users`, while `modules/` holds business domains (Financiero `docs/architecture.md`). This is recorded in its `docs/identity.md`.
- **Financiero test changes:** `IdentityTest::test_idp_mode_is_refused_until_it_has_a_user_store` was removed because idp mode now builds a directory, which needs a database. `SubjectLinkedUserDirectoryTest` covers the new behaviour, and the anonymous fake became `InMemoryUserDirectory`.
- `GenerateIdentityIssuerKeyCommandTest` writes keys into new directories under the system temp dir and leaves them there. Deleting them would need a recursive delete in test code, which the user's destructive-command policy forbids.
- Pint also reordered the existing imports of `config/auth.php`.

## Deferred (not run; the user deferred all test runs)

Only `php -l`, pint (AMS in the container; Financiero with AMS's pint binary and Financiero's `pint.json`) and commitlint (AMS) ran.

AMS, in this worktree's own database. After a server restart, or if `testing_ideal10_oauth_sso` does not exist, first run `php artisan migrate:fresh --seed --no-interaction --force --env=testing` with the same `-e` flags.
- Focused: `docker exec -u sail -e DB_HOST=mariadb-testing -e DB_DATABASE=testing_ideal10_oauth_sso ams-laravel.test-1 bash -lc 'cd /app/.claude/worktrees/ideal10-oauth-sso && php artisan test --parallel --processes=$(nproc) --compact --filter="Identity|LinkOfficeUsersToIdentityAccountsTest|MorphMapTest|SiteMergeFlagsOffTest"'`
- Full: the same command without `--filter`.

Financiero, in `/home/jhdg/ideal10/financiero-worktrees/oauth-sso` (needs `composer install` or a copied `vendor`; `TEST_DB_*` enables the database test):
- `vendor/bin/phpunit tests/Unit/Identity` (the new `Oidc/` tests, `SubjectLinkedUserDirectoryTest`, `IdentityTest`, `LegacyUserDirectoryDatabaseTest::test_an_email_finds_the_one_active_user_with_it`, `UserTableGuardTest`)
- `vendor/bin/phpunit tests/Unit/Http/Routing` (the two new routes against the legacy routing fixture)
- then the full suite (`composer test`).

Manual end-to-end (never done): enable the issuer locally (`IDENTITY_ISSUER_ENABLED=true`, `IDENTITY_ISSUER_URL=http://accounts.localhost`, `php artisan identity:keys`), then run `identity:client` and `identity:link-office-users` for the dev entity. Set Financiero's `IDENTITY_*` values and `IDENTITY_MODE=idp`, then sign in and out through "Ingresar con IDEAL.10". Financiero must be able to reach the issuer URL from its container: discovery, token and JWKS are server-to-server calls.

## Next steps

1. Run the deferred tests above and fix what fails.
2. Run the manual end-to-end check with the local Financiero container.
3. Admin screens for OAuth clients and identity accounts (console only today). Central password recovery by mail is done (2026-12-22).
4. Plan phase 3 rollout: Cubarral (`alcaldia`, `servicios_publicos`) first. Then back-channel logout and key rotation with two published keys. Office as a relying party is done (2026-12-22); Admin stays on its own sign-in.
