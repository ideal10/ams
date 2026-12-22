# Local Development

This document describes the local development shape visible in the 0.2 branch.
It is not a deployment guide.

## Stack

Backend:

- PHP 8.5 or newer (the images and CI use 8.6);
- Laravel 13;
- MySQL/MariaDB as the primary configured database;
- Stancl Tenancy;
- Valkey/Redis-compatible cache service;
- Soketi/Pusher-compatible broadcasting service;
- Mailpit for local mail;
- optional PostgreSQL service in compose.

Frontend:

- Node/npm;
- Vite;
- Vue 3;
- Inertia;
- Bootstrap 5;
- TypeScript.

## Environment File

Start from:

- `.env.example`.

Important local variables:

- `APP_NAME=AMS`;
- `APP_LOCALE=es_CO` (Colombian Spanish; falls back to `es`);
- `APP_URL=http://ams.localtest.me`, `APP_DOMAIN=ams.localtest.me` (see Dev Hosts and Network);
- `DB_CONNECTION=mysql`;
- `DB_DATABASE=ams`;
- `FINANCIERO_APP_HOST=financiero.localtest.me`, `FINANCIERO_APP_PORT=80`;
- `FINANCIERO_DB_DATABASE=financiero`;
- `TELESCOPE_ENABLED=false`;
- `PULSE_ENABLED=false`;
- `QUEUE_CONNECTION=sync`;
- `SESSION_DRIVER=file`.

Telescope and Pulse tables are created by application migrations
(`2018_08_08_100000_create_telescope_entries_table` and
`2023_06_07_000001_create_pulse_tables`), so the schema exists even when the
runtime flags above stay disabled.

The `FINANCIERO_*` variables are for the legacy/parallel Financiero service
used during refactor and migration work. Do not use those names for new AMS
domain code unless configuring that compatibility service.

## Docker/Sail Services

`compose.yaml` defines:

- `laravel.test`: main AMS app container;
- `financiero` and `financiero-db`: optional (Compose profile `financiero`) Financiero app, built from `./financiero/docker/dev/Dockerfile` with the checked-out submodule bind-mounted (works for its `master` and `main` branches), plus its own MariaDB, for testing AMS↔Financiero interoperability;
- `mariadb`: primary database service;
- `valkey`: cache/Redis-compatible service;
- `soketi`: local broadcasting service;
- `mailpit`: local mail service;
- `pgsql`: PostgreSQL service, available but not the primary default.

- `proxy` and `dns`: the dev entry point and resolver (see Dev Hosts and Network).

Published ports:

- `${APP_PORT:-80}:80` (`proxy`, both apps);
- `${VITE_PORT:-5173}:${VITE_PORT:-5173}` (`laravel.test`, Vite);
- `${FORWARD_FINANCIERO_DB_PORT:-3307}:3306` (Financiero's database).

## Dev Wizard

`docker/dev/bin/dev` is the one dev wizard (pure bash, self-contained: it
sources no other file). Every command accepts `--yes` to take all defaults
without prompts, which is also what happens when stdin is not a terminal.

| Command (`just` recipe) | What it does |
|---|---|
| `docker/dev/bin/dev` (`just menu`) | Menu over everything below, plus up/down/status/logs/shells |
| `docker/dev/bin/dev setup` (`just setup`) | First-time setup: `.env` defaults (domain, database, Xdebug), composer, Sail with `proxy` and `dns`, key, `migrate --seed` (admin user only), the identity issuer (`IDENTITY_ISSUER_ENABLED`, `IDENTITY_ISSUER_URL=http://<APP_DOMAIN>/accounts`, `identity:keys`), assets; then offers Financiero and asks which tenants to create (default `test1 test2`) |
| `docker/dev/bin/dev financiero` (`just fin-setup`) | Financiero: branch, database, Xdebug, multi-tenancy (default on when the checkout ships `register-tenant`), image, start, dependencies, `central-migrate` |
| `docker/dev/bin/dev tenant <slug>` (`just tenant <slug>`) | One tenant everywhere: `php artisan tenants:create <slug>` and `tenants:seed` in AMS, then offers to turn on every tenant feature flag (`tenants:feature`); with Financiero's tenancy on, an empty `fin_<slug>` database plus `register-tenant`; then the bridge, then SSO (below) |
| `docker/dev/bin/dev bridge <slug>` (`just bridge <slug>`) | Mints the tenant's service token in AMS, runs Financiero's `ams-configure` (`--tenant` with tenancy on), stores the inbound token on the AMS tenant, smoke-tests both directions; `bridge check <slug>` only tests |
| `docker/dev/bin/dev sso <slug>` (`just sso <slug>`) | With the issuer on: `identity:link-office-users`, offers the Office client (`identity:client --product=office`, Office then signs in only through the issuer), registers Financiero's client and passes it to `identity-configure --tenant` without printing the secret (rotating it when the client already exists), sets Financiero's `IDENTITY_ISSUER` and offers `IDENTITY_MODE=idp` |

A tenant only needs a slug: it becomes the tenant id and its subdomain in both
apps, and `tenants:create` fills the rest with placeholders (name
"Entidad de Prueba <Slug>", a NIT derived from the slug). No tenant is seeded
by `db:seed` any more. Every step is safe to re-run: what exists is kept.

With `FINANCIERO_TENANCY_ENABLED=true` (compose passes it as Financiero's
`TENANCY_ENABLED`), Financiero's `DB_*` point at its central registry (the
`financiero` database) and each tenant has its own database and its own bridge
tokens in the registry; the AMS URL (`AMS_SCHEME/HOST/PORT` in
`financiero/.env`) is shared. A new tenant's Financiero database is empty: its
pages need a schema before they work.

Both apps call each other with the browser's URLs. AMS prefixes the tenant
subdomain onto `FINANCIERO_APP_HOST` (`http://<tenant>.financiero.localtest.me`),
and Financiero prefixes it onto `AMS_HOST=ams.localtest.me`
(`http://<tenant>.ams.localtest.me`). Financiero's DB credentials come from
`FINANCIERO_DB_DATABASE/USERNAME/PASSWORD` (defaults `financiero`/`financiero`/`secret`).

For Financiero's production image (baked source, no bind mount) use
`docker compose -f compose.yaml -f compose.financiero-deploy.yaml --profile financiero up -d --build`.

Financiero's `main` branch, which the pinned submodule follows, calls
`/office/api/financiero` as AMS serves it. Its `master` branch still calls
`/private/api/financiero`; the bridge check reports that mismatch instead of
failing silently.

## Dev Hosts and Network

Every dev URL is a name under `localtest.me`, whose public DNS answers
`127.0.0.1` for any subdomain, so nothing has to be added to `/etc/hosts`:

| What | URL |
|---|---|
| AMS central, Admin, Site, identity issuer | `http://ams.localtest.me` (`/admin`, `/accounts`) |
| AMS tenant (Office, Counter) | `http://<tenant>.ams.localtest.me` |
| Financiero tenant | `http://<tenant>.financiero.localtest.me` |

Two small compose services make the same URL work inside the containers, for
server-to-server calls (the AMS↔Financiero bridge, the identity issuer's
discovery, token and JWKS calls):

- `proxy` (Caddy, `docker/dev/proxy/Caddyfile`) is the only service on host
  port `${APP_PORT:-80}`. It sends `*.financiero.localtest.me` to Financiero
  and every other host to AMS, passing the `Host` header on unchanged.
- `dns` (CoreDNS, `docker/dev/dns/Corefile`) is the DNS server of
  `laravel.test` and `financiero`: Docker still answers service names, and
  every `*.localtest.me` name is answered with the `proxy` service.

`*.localhost` would not work for this: curl, and so PHP's HTTP clients, answer
`*.localhost` with the calling container's own loopback without asking DNS.
The browser needs internet DNS to resolve `localtest.me`; a router with
DNS-rebinding protection that drops `127.0.0.1` answers has to allow that
domain. `DEV_DOMAIN` (default `localtest.me`), `DEV_NETWORK_SUBNET` (default
`172.31.253.0/24`) and `DEV_DNS_IP` (default `172.31.253.53`, inside that
subnet) change the domain and the `sail` network's addresses.

The `sail` network now has a fixed subnet: an existing setup has to recreate
it once with `docker compose --profile financiero down` before the next `up`
(volumes are kept). An existing `.env` keeps its old `APP_URL`/`APP_DOMAIN`
and `FINANCIERO_APP_HOST` until they are changed to the values above.

## Container Paths and Xdebug

AMS is mounted at `/app` in its container, as in the deploy image; Financiero
stays at `/var/www/html`. That lets one VS Code listener on port 9003
(`.vscode/launch.json`) tell the two apps apart by path.

Turn Xdebug on with `SAIL_XDEBUG_MODE=debug` (AMS) and
`FINANCIERO_XDEBUG_MODE=debug` (Financiero) in `.env`. Both connect only when
the request or command carries `XDEBUG_TRIGGER` (browser extension, an
`XDEBUG_TRIGGER=1` cookie, or `XDEBUG_TRIGGER=1 php artisan ...`); Financiero's
image default of connecting on every request is overridden by
`docker/dev/financiero-xdebug.ini`, mounted after the image's own ini.

## Common Commands

Install PHP dependencies:

```bash
composer install
```

Install frontend dependencies:

```bash
npm install
```

Generate app key if needed:

```bash
php artisan key:generate
```

Run tests:

```bash
php artisan test
```

Format PHP:

```bash
./vendor/bin/pint
```

Run frontend dev server:

```bash
npm run dev
```

Build frontend assets:

```bash
npm run build
```

Create an admin user:

```bash
php artisan app:create-admin-user
```

If using Sail, prefix commands with the project Sail command or container
execution pattern used by the team.

## Laravel Boost

Laravel Boost is available for local AI-assisted development:

```bash
php artisan boost:mcp
```

Boost-generated agent guidance and MCP configuration are checked in so agents
can discover Laravel-aware tools and AMS internal documentation context. See
`docs/ai-agent-integration.md` before changing `.ai/guidelines`, generated
agent files, or MCP configuration.

## Local Tenant Setup

`docker/dev/bin/dev tenant <slug>` creates a tenant in AMS (and Financiero) and
wires their bridge; see Dev Wizard. On its own, AMS's part is:

```bash
php artisan tenants:create test1            # tenant + domain test1, database created and migrated
php artisan tenants:seed --tenants=test1    # test users and property tax data
```

`tenants:create` also gives the tenant its entity, like Admin does. The seeded
Office user is `prueba` (funcionario@ams.com). In Admin, the entity wizard
(**Entidades → Crear entidad**, `/admin/entities/create`) creates an entity
together with a new tenant and its subdomain, and **Tenants → Create** still
creates a bare tenant; both run the same tenancy events (database creation and
migration).

Each tenant gets its entity when it is created, active and with the Office
and Counter portals on; check it at `/admin/entities` if portal routes answer
404. Reach
Counter (`/`) and Office (`/office/...`) on the tenant's subdomain
(`http://test1.ams.localtest.me`), not on the central domain: the tenancy
middleware is part of the behavior.

## Database Notes

Central schema migration:

- `database/migrations/2026_06_02_000000_create_central_schema_tables.php`.

Tenant schema migration:

- `database/migrations/tenant/2026_06_02_000000_create_tenant_schema_tables.php`.

Tenant migrations are configured through:

- `config/tenancy.php`;
- `database/migrations/tenant`.

The old SQL schema snapshots were removed after being converted back into
migrations. Laravel owns the `migrations` table, so dumped migration-history
tables and rows are not represented as application migrations.

## Testing Notes

Test folders are split by Admin and portal:

- `tests/Admin`;
- `tests/Office`;
- `tests/Counter`.

`tests/TenantTestCase.php` can initialize tenancy for tests by setting:

```php
protected $tenancy = true;
```

Because tenancy tests create and delete tenants, be careful with database state
and cleanup.

## Troubleshooting

If Vite assets do not load:

- verify `npm run dev` is running;
- verify `VITE_PORT`;
- verify the correct entry (`admin.ts`, `office.ts`, `counter.ts`) is included
  in the root Blade view.

If tenant routes fail:

- verify the request host/subdomain matches a tenant domain;
- verify the host is not listed as a central domain;
- verify tenant database exists;
- verify tenant migrations ran.

If Admin routes unexpectedly initialize tenancy:

- check route registration in `bootstrap/app.php`;
- check middleware groups;
- confirm the route is registered under `admin.web`, not `office.web` or
  `counter.web`.

If Counter pages show too much data:

- check controller props;
- check model `$with` eager-loaded relations;
- check appended attributes;
- add a Counter transformer/resource.

If calculator behavior changes unexpectedly:

- confirm the selected statute;
- confirm date/month ranges;
- confirm the fiscal year;
- confirm rate filters;
- confirm incentive discount behavior;
- confirm interest-rate availability;
- inspect assessment details, not only the total.
