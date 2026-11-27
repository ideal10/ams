# AMS as the SSO identity provider for ideal10 products

Status: proposal. Nothing here is implemented yet.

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
- **Issuer per tenant:** the issuer is the tenant host
  (`https://acme.webams.co`). Each tenant is its own IdP, so tokens, users and
  sessions never cross tenants. Central domains do not issue tenant tokens.
  This relies on `subdomain_tenancy_domains`; a tenant on a central-only
  domain cannot be an issuer.
- **Clients:** one OAuth client per (tenant, product), stored in the tenant
  schema. Financiero's existing `financiero_service` principal (Sanctum,
  machine-to-machine) stays as is and is separate from user SSO.
- **Subject identifier:** stable tenant user ULID as `sub`; `email` and
  `email_verified` as claims. Financiero maps `sub` to its local user on first
  login (match by email once, then store `sub`).
- **Claims:** keep minimal (name, email, tenant id, role names). Authorization
  stays in each product; SSO only authenticates.
- **Sessions and logout:** RP-initiated logout first. Back-channel logout is a
  later phase.
- **Library:** Laravel Passport (OIDC via an extension) or `league/oauth2-server`
  directly. Passport is not installed, so adding either needs dependency
  approval. Passport's central-schema migrations and keys need a per-tenant
  strategy; decide before building.

## Financiero side

Financiero is plain PHP with no framework. Add one small `App\` service
(per the multi-tenancy decoupling plan) that does the OIDC code flow against
the tenant's AMS issuer, validates the ID token, and creates the existing
Financiero session. Issuer URL and client credentials come from the
per-tenant config, not hardcoded.

## Phases

1. **IdP core in AMS:** keys, discovery and JWKS, authorize/token/userinfo
   endpoints, client model, consent skipped for first-party clients. Tests.
2. **AMS as its own RP (optional):** Admin to Private hand-off if wanted.
3. **Financiero login via AMS** for `alcaldia` and `servicios_publicos`
   (Cubarral) first, behind a per-tenant flag, with password login kept.
4. **Logout, user provisioning rules, rollout** to the remaining instances once
   `refactor/docker` merges.

## Open questions

- Passport vs `league/oauth2-server`, and where signing keys live per tenant.
- Do Financiero users with no AMS account get auto-provisioned, blocked, or
  linked manually?
- Should the Private embed iframe flow reuse this session instead of its
  current handoff?
- Admin (central) users: separate issuer on the central domain, or out of scope?
