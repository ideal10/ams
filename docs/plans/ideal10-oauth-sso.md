# AMS as the SSO identity provider for ideal10 products

Status: phase 1 (central identity store and issuer core) and the Financiero side of phase 3 implemented on 2026-12-21, **dark** (off unless `IDENTITY_ISSUER_ENABLED`; Financiero stays on `IDENTITY_MODE=legacy`). Office as a relying party, central password recovery and the IDEAL.10-only Financiero login added on 2026-12-22 (last section); tests run that day. What was built, the decisions taken on the open questions and what is left: "Implementation (2026-12-21)" below and `docs/plans/ideal10-oauth-sso-handoff.md`.

## Order

This branch sits on `feature/ideal10-site-merge` and below `feature/parties`. The roadmap, the unified entity model and the stacking rules are in `docs/plans/ideal10-ecosystem.md`.

What the earlier branches give this one:
- **Stable identities.** entity-portals renames `PrivateUser` → `OfficeUser` (`office` guard) and `PublicUser` → `CounterUser` (`counter` guard). It also registers morph aliases, so `sub` mapping and token tables never depend on class names.
- **One entity per organization.** Central `entities` (entity-portals) can exist without a tenant. site-merge gives each entity a shared `subdomain` from which its Financiero host (`{subdomain}.` + `FINANCIERO_APP_HOST`) and AMS host are built, so OAuth clients and redirect URIs are derived per (entity, product) instead of being typed in by hand.
- **Entity data in the tenant.** Legal name and contact details live in tenant `entity_settings` (tenant-settings). The central issuer cannot read them, so claims use central `entities` data only.
- **One Admin.** site-merge serves Admin only on `APP_ADMIN_DOMAINS` (`ideal-10.com`), with ideal-10 users merged into `admin_users`. That is the place to manage clients and keys.

Names below use the post-rename vocabulary (`Office`, `Counter`).

## Goal

A staff member signs in once, on AMS, and is signed in to Financiero without a
second login. AMS is the identity provider (IdP). AMS and Financiero are
relying parties (RPs). Financiero is the first external client.

## Why AMS

Staff accounts already live in AMS (tenant schema), and tenancy is now
addressable by subdomain on more than one central domain
(`acme.webams.co`). Financiero is a per-office deployment (~46 checkouts) with
its own users and no shared identity.

## Proposed design

- **Protocol:** OAuth 2.0 authorization code + PKCE, with OpenID Connect on top
  (`openid profile email`, ID token, `/.well-known/openid-configuration`,
  JWKS). No implicit or password grants.
- **One central issuer (decided 2026-12-10):** a single IdP on a central host
  (`https://accounts.ideal-10.com` or a path on `ideal-10.com`; pick at
  implementation). It serves every entity, including entities without a
  tenant (for example a Financiero-only office), which a per-tenant issuer
  could not. Tokens carry an `entity` claim (entity ULID and slug) so each
  product scopes the session to one entity.
- **Central identity store:** central accounts for entity staff, scoped to
  entities (a person may belong to more than one). For entities with a tenant,
  each account links to its tenant `office_users` row (entity id + office user
  ULID), so Office keeps its users, roles and permissions; for tenant-less
  entities the central account is the only record. How existing
  `office_users` are linked or migrated is the first design task (see open
  questions).
- **Clients:** central OAuth clients, one per (entity, product), with redirect
  URIs built from the entity's `subdomain` and env hosts. Financiero's existing
  `financiero_service` principal (Sanctum, machine-to-machine) stays as is and
  is separate from user SSO.
- **Subject identifier:** the central account ULID as `sub`; `email` and
  `email_verified` as claims. Financiero maps `sub` to its local user on first
  login (match by email once, then store `sub`).
- **Claims:** keep minimal (name, email, `entity`, role names when the account
  is linked to a tenant user). Claims come from central data; authorization
  stays in each product, SSO only authenticates.
- **Sessions and logout:** RP-initiated logout first. Back-channel logout is a
  later phase.
- **Library:** Laravel Passport (OIDC via an extension) or `league/oauth2-server`
  directly. Passport is not installed, so adding either needs dependency
  approval. With a central issuer, Passport's central
  migrations and a single key pair fit as they are.

## Financiero side

The financiero work lives on financiero's own `feature/ideal10-oauth-sso` (its tip is in `stack-handoff.md`, on `feature/ica-tax`), the companion of this branch, stacked since 2026-12-26 on financiero's `feature/ideal10-site-merge`, which reads the help and the general publications through the AMS bridge (see "Financiero companion branches" in the roadmap). The AMS submodule pointer is not moved to it. Status there (`docs/identity.md`): phase 0 (inventory of every `usuarios` query, with a guard test), phase 1 (`App\Identity`: `UserDirectory`, `LoginSession`, `IDENTITY_MODE=legacy|idp`) and phase 6 (sign-in through the central issuer described here, `App\Identity\Oidc`) are done. Keep its `sub` and `entity` wording in step with this plan.

Financiero is plain PHP with no framework. Add one small `App\` service
(per the multi-tenancy decoupling plan) that does the OIDC code flow against
the central AMS issuer, validates the ID token, and creates the existing
Financiero session. The issuer URL is shared; client credentials
come from each deployment's config, not hardcoded.

## Phases

1. **Central identity store and IdP core in AMS:** central staff accounts
   linked to tenant `office_users`, keys, discovery and JWKS, authorize/token/userinfo
   endpoints, client model, consent skipped for first-party clients. Tests.
2. **AMS as its own RP (optional):** Admin to Office hand-off if wanted.
3. **Financiero login via AMS** for `alcaldia` and `servicios_publicos`
   (Cubarral) first, behind a per-entity flag, with password login kept.
4. **Logout, user provisioning rules, rollout** to the remaining instances once
   `refactor/docker` merges.

## Open questions

- Passport vs `league/oauth2-server` (dependency approval needed).
- Central accounts: link existing `office_users` by email on first sign-in,
  or provision central accounts for every Office user up front? What happens
  when one person works for two entities?
- Issuer host: `accounts.ideal-10.com` or a path on `ideal-10.com`.
- Do Financiero users with no AMS account get auto-provisioned, blocked, or
  linked manually?
- Should the Office embed iframe flow reuse this session instead of its
  current handoff?
- Admin (central) users: also signed in by the central issuer, or out of scope?

## Implementation (2026-12-21)

Lands dark: with `IDENTITY_ISSUER_ENABLED` unset no issuer route is registered, the tables stay empty and nothing is sent anywhere (`tests/Admin/Feature/Identity/IdentityIssuerFlagsOffTest`). It is a config switch, not a per-tenant Pennant flag, because the issuer is central; the per-entity switch is whether the entity has an OAuth client (`identity:client`) and Financiero's `IDENTITY_MODE`.

AMS (`config/identity.php`, `app/Services/Identity`, `app/Http/Controllers/Identity`, `routes/identity/{api,web}.php`, views `resources/views/identity`):
- **Protocol:** authorization code + PKCE (S256 required), discovery (`/.well-known/openid-configuration`), JWKS (`/oauth/jwks`), token (`/oauth/token`, `client_secret_basic` or `_post`), userinfo (`/oauth/userinfo`), RP-initiated logout (`/oauth/logout`, by `client_id` or `id_token_hint`). No implicit, password or refresh grants. Issuer routes are bound to the host (and path) of `IDENTITY_ISSUER_URL` and registered before every other host route.
- **Library:** none added. ID tokens are RS256 JWTs signed with ext-openssl (`App\Services\Identity\Jwt`, `SigningKey`; key from `IDENTITY_ISSUER_PRIVATE_KEY` or `php artisan identity:keys`). Passport and `league/oauth2-server` would need dependency approval; the small surface did not justify one.
- **Store (central, migration `2026_12_21_130000`):** `identity_accounts` (ULID = `sub`, own password, `identity` session guard), `identity_memberships` (account × entity, with the tenant `office_user_id` and a copy of its role names), `oauth_clients` (one per entity and product, hashed secret, exact redirect URIs), `oauth_authorization_codes` and `oauth_access_tokens` (SHA-256 of the value, short-lived, a reused code revokes its token).
- **Claims:** `sub`; `profile` → `name`; `email` → `email`, `email_verified`; `entity` → `entity {id, slug, subdomain, name}` plus `roles` and `office_user_id` when the membership is linked to an Office user. All central data.
- **Sign-in page:** a plain Blade page (email and password, five attempts a minute), no frontend bundle. All clients are first-party: no consent screen.
- **Console:** `identity:keys`, `identity:client {entity}` (Financiero redirect URIs derived from `Entity::financieroUrl()`; prints the `IDENTITY_*` values Financiero needs; `--rotate-secret`, `--revoke`), `identity:link-office-users {entity}`.

Decisions on the open questions:
- Library: neither Passport nor `league/oauth2-server`; Laravel primitives plus ext-openssl.
- Central accounts: provisioned up front per entity with `identity:link-office-users` (matched by email; a new account copies the Office password hash; role names refreshed on every run; removed users' memberships deactivated). One person in two entities is one account with two memberships.
- Issuer host: configurable; `https://accounts.ideal-10.com` is the documented example, a path on `ideal-10.com` also works.
- Financiero users with no AMS account: not auto-provisioned. Since 2027-01-01 an equal email links nothing: see "Registration by ID number" below.
- Office embed iframe and Admin users: unchanged, out of scope for now.

Not done yet: Admin screens for clients and accounts (console only), back-channel logout, refresh tokens, key rotation with more than one published key, the per-entity rollout (phase 4).

## Office sign-in, password recovery and the IDEAL.10-only Financiero login (2026-12-22)

- **Phase 2 for Office only.** An entity's Office signs in through IDEAL.10 when the issuer is on and the entity has an `office` client (`identity:client {entity} --product=office`). Its login page then only shows "Ingresar con IDEAL.10", password posts are refused, and there is no fallback. Admin and Counter keep their own sign-in. Office redeems its code in process (`AuthorizationCodeGrant`, the token endpoint's own checks) and verifies the ID token with the issuer's key, so it stores no client secret. The membership for the entity names the Office user.
- **Central passwords by mail** on the issuer (`password/forgot`): every active account gets the link after its email (the step that confirmed the old password was removed on 2027-01-01); unknown emails get the same answer and no mail. Own token table `identity_password_reset_tokens`, broker `identity_accounts`, mail "Cree o cambie su contraseña IDEAL.10".
- **Issuer pages** take the Site design system through `resources/css/identity.css`.
- **Financiero** in `IDENTITY_MODE=idp` shows only the IDEAL.10 screen (with "¿Olvidó su contraseña?" to the issuer) and refuses password logins.

Details and how to enable: `docs/plans/ideal10-oauth-sso-handoff.md`.

## Direct sign-in (2026-12-28)

The screens with only "Ingresar con IDEAL.10" are gone (user decision). In both products the login page redirects to the authorization endpoint at once: the issuer detects its own session cookie, which the products cannot read from their hosts, and answers with a code, or shows the one login page. A failed sign-in returns to the product's login with `?sso=failed`, which shows the reason and starts nothing by itself, so it cannot loop; "Usar otra cuenta" sends `prompt=login`.

## Registration by ID number (2027-01-01)

Financiero no longer finds the local user by email: the token names it. How to run it is in `docs/deployment.md`, "Identity Issuer".

- **Accounts.** People register with a verified email, and write their name and ID number once (`App\Services\Identity\DocumentNumber`). Only an operator changes the number.
- **Users.** `identity_financiero_users` has the users of each entity's Financiero, read by `identity:import-financiero-users` and every hour. An entity is open to registration when its client works and its users were read.
- **Link.** One user has one account, and one account has one user in each entity. It is made by the user's old password, checked live by that Financiero and only when the number is the same, or by an operator who approves the request (`identity_access_requests`). An equal number or email alone gives no access, and shows nothing once someone else has proved the number.
- **Who may enter** (`IdentityAccount::mayEnter()`): a Financiero takes linked accounts and the support account; Office keeps its memberships.
- **Claims.** A Financiero's token carries `financiero_user` (`id` and `document_hash`, SHA-256 of `{sub}:{document as Financiero sent it}`) with any scope, or `support: true`. Financiero refuses a user whose document is no longer that one.
