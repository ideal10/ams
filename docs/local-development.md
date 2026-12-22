# Local Development

This document describes the local development shape visible in the 0.2 branch.
It is not a deployment guide.

## Stack

Backend:

- PHP 8.2 or compatible with `composer.json`;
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

The Financiero services are off by default and are driven by interactive
bash utilities in `docker/dev/bin/` (pure bash, no dependencies; every one
accepts `--yes` to take all defaults non-interactively):

| Command (`just` recipe) | What it does |
|---|---|
| `docker/dev/bin/menu` (`just menu`) | Pretty top-level menu over everything below |
| `docker/dev/bin/setup` (`just setup`) | AMS first steps: `.env` defaults, composer, Sail, key, migrations, demo tenant, assets |
| `docker/dev/bin/financiero` (`just fin-setup`) | Financiero env: pick `master` or `main`, ports/DB/xdebug, build, start, dependencies |
| `docker/dev/bin/bridge` (`just bridge`) | Mints the tenant service token, runs Financiero's `ams-configure`, stores the inbound token in AMS, smoke-tests both directions |

Both apps call each other with the browser's URLs. AMS prefixes the tenant
subdomain onto `FINANCIERO_APP_HOST` (`http://<tenant>.financiero.localtest.me`),
and Financiero prefixes it onto `AMS_HOST=ams.localtest.me` in
`financiero/.env` (`http://<tenant>.ams.localtest.me`). Any tenant works, with
no aliases. Financiero's DB credentials come from
`FINANCIERO_DB_DATABASE/USERNAME/PASSWORD` (defaults `financiero`/`financiero`/`secret`).

For Financiero's production image (baked source, no bind mount) use
`docker compose -f compose.yaml -f compose.financiero-deploy.yaml --profile financiero up -d --build`.

Financiero's `main` branch still calls `/office/api/financiero` while AMS
serves `/private/api/financiero`; the bridge check reports that mismatch
instead of failing silently. Financiero's `master` matches AMS.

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

Admin tenant management exists under Admin routes. Tenant creation should:

- create central tenant record;
- create tenant domains;
- trigger tenant database creation and migration through tenancy events.

For manual testing:

1. create or seed an admin user;
2. sign into Admin on the central domain;
3. create a tenant and domain/subdomain;
4. access Public or Private routes through the tenant domain/subdomain;
5. seed tenant data if needed.

Do not test tenant routes only on the central domain. The tenancy middleware is
part of the behavior.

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

Test folders are split by subapp:

- `tests/Admin`;
- `tests/Private`;
- `tests/Public`.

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
- verify the correct subapp entry is included in the root Blade view.

If tenant routes fail:

- verify the request host/subdomain matches a tenant domain;
- verify the host is not listed as a central domain;
- verify tenant database exists;
- verify tenant migrations ran.

If Admin routes unexpectedly initialize tenancy:

- check route registration in `bootstrap/app.php`;
- check middleware groups;
- confirm the route is registered under `admin.web`, not `private.web` or
  `public.web`.

If Public pages show too much data:

- check controller props;
- check model `$with` eager-loaded relations;
- check appended attributes;
- add a Public transformer/resource.

If calculator behavior changes unexpectedly:

- confirm the selected statute;
- confirm date/month ranges;
- confirm the fiscal year;
- confirm rate filters;
- confirm incentive discount behavior;
- confirm interest-rate availability;
- inspect assessment details, not only the total.
