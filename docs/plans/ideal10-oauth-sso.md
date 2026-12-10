# AMS as the SSO identity provider for ideal10 products

Status: proposal, issuer model decided 2026-12-10 (one central issuer). Nothing here is implemented yet.

## Order

This branch is last in a four-branch stack: `main` → `feature/entity-portals` → `feature/tenant-settings` → `feature/ideal10-site-merge` → **`feature/ideal10-oauth-sso`**. It is stacked on the site-merge tip and gets re-planned in detail once those three have landed. The roadmap, the unified entity model and the stacking rules are in `docs/plans/ideal10-ecosystem.md`.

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

The financiero work lives on financiero's own `feature/ideal10-oauth-sso`, the companion of this branch, stacked on financiero's `feature/entity-portals` and based on financiero's `main` (see "Financiero companion branches" in the roadmap). It is checked out as the `financiero` submodule of this worktree; the AMS submodule pointer is not moved to it. Status there (`docs/identity.md`): phase 0 (inventory of every `usuarios` query, with a guard test) and phase 1 (`App\Identity`: `UserDirectory`, `LoginSession`, `IDENTITY_MODE=legacy|idp`) are done; its phase 6 is sign-in through the central issuer described here. Keep its `sub` and `entity` wording in step with this plan.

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
