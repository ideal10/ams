# Deployment

AMS ships as two Docker images built from the same commit:

- **app node** (`ghcr.io/ideal10/ams-app`): the FrankenPHP web server, the
  queue workers and the Site's renderer under supervisord. Run it as N replicas behind the load
  balancer.
- **schedule node** (`ghcr.io/ideal10/ams-schedule`): runs migrations on boot,
  then the scheduler. Run exactly one per environment.

This document covers general deployment and includes Coolify-specific guidance
where it differs from the defaults.

---

## Image Overview

The production Dockerfile lives at `docker/deploy/Dockerfile`. One multi-stage
build produces both images:

1. **php** (`dunglas/frankenphp:php8.6-alpine`): the PHP extensions, compiled
   once and shared by every later stage. PHP 8.6 images ship without PECL, so
   `redis` is built from the phpredis release (`PHPREDIS_VERSION`). The image also ships the `php` CLI.
2. **vendor**: `composer install --no-dev` and an optimized autoloader.
3. **schedule** target: source and `vendor/` only, no Node, and the base
   image's health check disabled (no web server runs there).
4. **app** target: source, `vendor/`, supervisord, and Node 26 from Alpine's
   repository with `npm ci` for the boot build. PDFs are rendered by dompdf,
   which needs only the `gd` extension, so the image carries no browser. The
   one PDF binary is `qpdf`, which merges the persuasive invoice PDFs into
   `bundle.pdf` (`GenerateMassPersuasiveInvoiceDocuments`) without holding
   every input open, so large runs stay within the container's `ulimit -n`.

The web server is **Caddy** bundled in FrankenPHP
(`docker/deploy/Caddyfile`). `auto_https off` is set — TLS termination is
expected at the reverse-proxy layer (Coolify, Traefik, Nginx, etc.).

---

## Frontend Build on Boot

The images carry **no per-environment configuration**: there is no `.env` at
build time. Wayfinder bakes the central domain into the admin route URLs and
Vite inlines every `VITE_*` value, so an app node builds both when it starts,
from that environment's runtime variables:

1. `php artisan wayfinder:generate`
2. `npm run build` (dependencies are already in the image; nothing is
   installed at boot). This also builds the Site's server-side rendering
   bundle, `bootstrap/ssr/ssr.js`, which the `ssr` program
   (`inertia:start-ssr`) serves for the Site's titles and link previews. If it
   stops, or does not answer in three seconds, pages are drawn in the browser.
   supervisord brings back a stopped one.

The Admin pages import the Site's routes, which exist only on a domain listed
in `APP_SITE_DOMAINS`. Without such a domain the build cannot succeed, so an app
node stops right away and says so (`entrypoints/require-site-domain.sh`).

The web server starts only after the build, so a node passes its health check
only once its assets exist. Every replica of a commit builds the same files
with the same hashes, so a page served by one node can load its assets from
another. This is what lets the exact digest tested on staging be promoted to
production (see [Release Flow](#release-flow)).

### Possible Evolution: Build Once, No Boot Build

The boot build is a deliberate compromise. It costs a slower node start and
keeps Node and `node_modules` in the `app` image. It exists only because two
kinds of value reach the bundle at build time. Both can be moved to runtime,
which would make the image a plain build-once artifact with no `.env` and no
boot step. This is **not implemented**; it is the intended direction if the
boot build becomes a problem.

| Build-time value today | Where it is baked | Runtime replacement |
|---|---|---|
| `VITE_PUSHER_*` | `resources/js/counter.ts` | `App\Services\BroadcastConfig::forClient()` renders `window.BroadcastConfig` in the Blade layouts, read from `config('broadcasting.connections.pusher.*')` (the same `PUSHER_*` runtime variables) |
| `VITE_APP_NAME` | `resources/js/shared/composables/useAppName.ts` | `App\Services\AppConfig::forClient()` renders `window.AppConfig`, the same way Ziggy's `@routes` renders `window.Ziggy` |
| Central domain in Wayfinder admin routes | generated `resources/js/{actions,routes}/**` | see below |

Wayfinder writes the domain of any route registered with `->domain()` into its
generated URL (`//<domain>/admin/...`). Only the admin routes are
domain-bound (`bootstrap/app.php` loops over `tenancy.central_domains`); the
Office and Counter routes generate host-less URLs. Ten admin Vue files import
those actions, and the admin pages are only ever served from the central host,
so a host-less `/admin/...` URL behaves the same. The preferred way to get
there is to register the admin routes **without** `->domain()` while
`wayfinder:generate` runs (a build-only switch in `bootstrap/app.php`), so the
generated URLs carry no domain while the runtime constraint is untouched.
Stripping the domain from the generated files with `sed` is simpler but
fragile, because `@laravel/vite-plugin-wayfinder` regenerates them during
`npm run build`. If used, run it after generation by overriding the plugin's
`command` option.

Points to settle when implementing it:

- Guard Echo setup when no Pusher key is configured instead of passing an empty
  key.
- Decide the app-name fallback (`AMS` or `FinancieroAMS`).
- The build still needs a bootable `.env`: `COPY .env.example .env`, a static
  file with no environment-specific values.
- Add a test that the built bundle and generated routes contain no domain.
- Remove `VITE_*` from the environment templates and from the
  [Frontend](#frontend-read-by-the-boot-build) variables below, and drop the
  `wayfinder:generate` and `npm run build` steps from `app-node.sh`.

---

## Runtime Environment Variables

Set these in Coolify (or your deployment platform) at runtime. The app's
entrypoint runs `php artisan config:cache` on startup using these values.

### Required

| Variable | Notes |
|---|---|
| `APP_NAME` | `AMS` or `AMS (Staging)` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Generate with `php artisan key:generate --show` |
| `APP_URL` | Full URL with scheme: `https://ams.example.com` |
| `APP_DOMAIN` | **Bare domain, no scheme:** `ams.example.com` — this is the tenancy central domain. Tenant subdomains are derived from it. Comma-separate several central domains; restrict subdomain tenancy with `APP_SUBDOMAIN_TENANCY_DOMAINS` (default: all) and Admin/Site hosting with `APP_ADMIN_DOMAINS` (default: all; other central domains redirect their apex to the first admin domain). |
| `APP_SITE_DOMAINS` | Admin domains that also serve the IDEAL.10 marketing Site (home, `/nosotros`, `/contacto`, `/entidades`, ...). **Required by the app node**, even before the ideal-10.com cutover: at least one must be a domain that serves Admin (in `APP_ADMIN_DOMAINS`, or in `APP_DOMAIN` when that is unset). A listed domain serves the Site at `/` instead of the AMS welcome page. Comma-separated. |
| `DB_HOST` | MariaDB host |
| `DB_PORT` | `3306` |
| `DB_DATABASE` | Central database name |
| `DB_USERNAME` | Database user |
| `DB_PASSWORD` | Database password |
| `REDIS_HOST` | Valkey/Redis host |
| `REDIS_PASSWORD` | Redis auth (if configured) |
| `REDIS_PORT` | `6379` |
| `CACHE_DRIVER` | `redis` — every app replica must see the same cache |
| `SESSION_DRIVER` | `redis` — a request can land on any replica |
| `QUEUE_CONNECTION` | `redis` — any replica's worker can take a job |

### Node Settings

| Variable | Node | Notes |
|---|---|---|
| `RUN_MIGRATIONS` | schedule | `true` runs `migrate --force` and `tenants:migrate --force` before the scheduler starts. Never set it on app nodes. |
| `QUEUE_WORKERS` | app | Queue worker processes per replica, default `1` |
| `QUEUE_MEMORY_LIMIT` | app | PHP `memory_limit` for each queue worker, default `2G` |
| `QUEUE_TRIES` | app | `queue:work --tries` for jobs without their own `$tries`, default `3` |
| `BRIDGE_WORKERS` | app | Workers of the `financiero` queue per replica, default `2` |

### Frontend (read by the boot build)

| Variable | Value |
|---|---|
| `VITE_APP_NAME` | Usually `${APP_NAME}` |
| `VITE_PUSHER_APP_KEY` | `${PUSHER_APP_KEY}` |
| `VITE_PUSHER_HOST` | Public Soketi host, as the browser reaches it |
| `VITE_PUSHER_PORT` | `${PUSHER_PORT}` |
| `VITE_PUSHER_SCHEME` | `${PUSHER_SCHEME}` |
| `VITE_PUSHER_APP_CLUSTER` | `${PUSHER_APP_CLUSTER}` |

### Recommended

| Variable | Recommended value |
|---|---|
| `SESSION_LIFETIME` | `120` (minutes) |
| `LOG_CHANNEL` | `stderr` (Coolify captures stdout/stderr) |
| `LOG_LEVEL` | `error` |

### Embedding in Financiero (cross-site)

When Financiero embeds AMS pages from a different site than the tenant host,
the session cookie must be third-party safe or the embedded login silently
fails. Set these on the AMS web service (HTTPS is required):

| Variable | Value |
|---|---|
| `SESSION_SAME_SITE` | `none` |
| `SESSION_SECURE_COOKIE` | `true` |
| `SESSION_PARTITIONED_COOKIE` | `true` |

Safari blocks third-party cookies outright, so embedded use there needs both
apps on the same site.

### Observability (Disabled by Default)

| Variable | Notes |
|---|---|
| `TELESCOPE_ENABLED` | `false` — enable only for debugging; guarded by admin auth under `/admin/telescope` |
| `PULSE_ENABLED` | `false` — enable for monitoring dashboards under `/admin/pulse` |

### Mail

| Variable | Notes |
|---|---|
| `MAIL_MAILER` | `smtp` or `ses` |
| `MAIL_HOST` | SMTP host |
| `MAIL_PORT` | SMTP port |
| `MAIL_USERNAME` | SMTP user |
| `MAIL_PASSWORD` | SMTP password |
| `MAIL_FROM_ADDRESS` | Sender address |
| `MAIL_FROM_NAME` | Sender name |

### Broadcasting (Soketi)

AMS uses a Pusher-compatible broadcast server (Soketi or equivalent). Required
if real-time features are active:

| Variable | Notes |
|---|---|
| `PUSHER_APP_ID` | Soketi app ID |
| `PUSHER_APP_KEY` | Soketi app key |
| `PUSHER_APP_SECRET` | Soketi app secret |
| `PUSHER_HOST` | Soketi host (usually same domain or separate service) |
| `PUSHER_PORT` | `6001` |
| `PUSHER_SCHEME` | `http` (TLS termination upstream) |

### Legacy Financiero Bridge (if active)

| Variable | Notes |
|---|---|
| `FINANCIERO_APP_HOST` | Base domain of the Financiero deployments (`ideal-10.com`): API calls and the entity links shown in Admin and the Site use `{subdomain}.FINANCIERO_APP_HOST` |
| `FINANCIERO_APP_SCHEME` | `https` in production |
| `FINANCIERO_APP_PORT` | Port of the Financiero service (`443` with `https`); API calls always use it, entity links only when it is not the scheme's default |
| `FINANCIERO_DB_HOST` | Financiero database host |
| `FINANCIERO_DB_DATABASE` | Financiero database name |
| `FINANCIERO_DB_USERNAME` | Financiero DB user |
| `FINANCIERO_DB_PASSWORD` | Financiero DB password |

### Identity Issuer (SSO, off by default)

AMS can be the one OpenID Connect issuer that signs staff in to Financiero and the other products (`docs/plans/ideal10-oauth-sso.md`). It lands dark: with `IDENTITY_ISSUER_ENABLED` unset no issuer route exists.

| Variable | Notes |
|---|---|
| `IDENTITY_ISSUER_ENABLED` | `true` serves the issuer. Default `false` |
| `IDENTITY_ISSUER_URL` | Issuer identifier and where it is served, e.g. `https://accounts.ideal-10.com` (a path such as `https://ideal-10.com/accounts` also works). Add the host to `APP_DOMAIN` |
| `IDENTITY_ISSUER_PRIVATE_KEY` | RSA private key (PEM, `\n` for line breaks) that signs ID tokens. Without it the key is read from `IDENTITY_ISSUER_PRIVATE_KEY_PATH` (default `storage/app/private/identity/issuer-private.pem`, written by `php artisan identity:keys`). With more than one app node use the variable, so all of them sign with the same key |
| `IDENTITY_CODE_TTL`, `IDENTITY_TOKEN_TTL` | Seconds an authorization code (default 60) and an access/ID token (default 3600) live |
| `IDENTITY_NUMBERS_PER_IP_PER_DAY` | ID numbers that may be registered in a day from one IP (default 300). Raise it for a day if a big entity registers from one address |

Clients: `php artisan identity:client {entity}` registers the entity's Financiero and prints its `IDENTITY_*` settings and the `identity-configure` line to run there (several entities can be given at once). Running it again keeps the addresses and the secret, and a revoked client stays revoked until `--rotate-secret`; `php artisan identity:link-office-users {entity}` gives the entity's Office users central accounts.

Office: `php artisan identity:client {entity} --product=office` switches the entity's Office to IDEAL.10 sign-in. Its login page then goes straight to the issuer (whoever already has a session there enters without a click; only a failed sign-in shows a page), password logins are refused, and there is no fallback form; `--revoke` switches it back. Link the Office users first (`identity:link-office-users`), or nobody can sign in. Office redeems its codes in process, so it needs no settings. The redirect URI is `{office URL}/sso/callback`; pass `--redirect-uri` when the entity is reached on another host.

Passwords: people create or change their central password from a link mailed by `{IDENTITY_ISSUER_URL}/password/forgot`. Every active account gets it after writing its email; the page answers the same for an unknown one. It needs a working `MAIL_*` setup.

Registration: staff create their own account at `{IDENTITY_ISSUER_URL}/register` with a verified email and their ID number. "Sus entidades" then lists where that number is an active Financiero user, and each entity is verified once with its old Financiero username and password. AMS checks them live with that Financiero, over `https` only, and never keeps them. Until a person is linked to a user, that Financiero does not let them in.

Before an entity switches:

1. `php artisan identity:client {entity}` and `identity-configure` on its Financiero, with the line it prints. AMS and that Financiero use the same secret for the import and the live check, so a client registered before this version needs `--rotate-secret`.
2. `php artisan identity:import-financiero-users {entity} --dry-run`, then without it: reads the entity's users, which opens the entity for registration. The scheduler refreshes every open entity each hour (`--refresh`).
3. The entity's administrator registers and verifies first.

Approvals: whoever cannot verify asks for approval, and an operator decides in Admin → Financiero → Acceso a Financiero. The permission `identity-access.update` can give access to any entity's Financiero, so give it to few people. Undoing a link does not end a Financiero session already open: the entity deactivates the user for that.

Support: `php artisan identity:support {email} --grant` makes the one shared account that enters every Financiero as user 1, `--send-link` mails the link to choose its password (16 characters or more) and `--revoke` takes it away. Use `--send-link` again whenever someone leaves the team: it also closes its sessions. Every entry is in Admin → Auditoría.

---

## Node Types

| Node | Image | Runs | Replicas |
|---|---|---|---|
| App | `ams-app` | supervisord: `web` (FrankenPHP), `queue` (`queue:work` × `QUEUE_WORKERS`), `bridge` (the `financiero` queue × `BRIDGE_WORKERS`) and `ssr` (`inertia:start-ssr`) | N, behind the load balancer |
| Schedule | `ams-schedule` | migrations (if `RUN_MIGRATIONS=true`), then `schedule:work` | **exactly 1** |

Both entrypoints source `docker/deploy/entrypoints/base.sh`, which checks the
required variables, creates the storage directories and the `public/storage`
symlink, and rebuilds the config cache. The app node then builds the frontend
(see [Frontend Build on Boot](#frontend-build-on-boot)) and starts supervisord.

Every scheduled command declares `onOneServer()`, so even a second scheduler
(a scaled service or an overlapping deploy) cannot run the same command twice
in one minute. It takes its lock in the shared Redis cache.

`/up` is the health check: `200 {"status":"up"}`, or `500` when a
`DiagnosingHealth` listener fails. The app image declares it as its Docker
`HEALTHCHECK`.

### Coolify — Docker Compose Stack

`docker/deploy/compose.yaml` is the reference stack for one environment. Deploy
it as a Coolify **Docker Compose** resource:

- `app`: `ghcr.io/ideal10/ams-app:${AMS_TAG}` with `APP_REPLICAS` replicas
  (Traefik balances requests across them);
- `schedule`: `ghcr.io/ideal10/ams-schedule:${AMS_TAG}` with
  `RUN_MIGRATIONS=true`;
- one `storage` volume mounted at `/app/storage` on both.

`app` restarts by itself when it stops with an error (for example, if Redis was away when
it started). `schedule` does not: it migrates when it starts, so after a failed migration it
would try again in a loop. Start it by hand when the database was away or the server
rebooted. Coolify has its own restart setting: check that it agrees.

The stack gives a stopping node 180 seconds (`stop_grace_period`), so running
jobs can finish. If Coolify does not use this file, set that stop timeout in its
panel.

`AMS_TAG` is `staging` or `production`, the floating tags CI moves. MariaDB,
Valkey and Soketi stay the environment's existing services. Soketi is not
replicated: app nodes only call its HTTP API, so one instance serves any number
of them.

---

## Database Setup

### Central Database

Before first launch, create the empty central database. The schedule node runs
the central migrations when it starts (see [Migrations on Deploy](#migrations-on-deploy)).

Then create the initial admin user from an app node:

```bash
php artisan app:create-admin-user {name} {username} {password}
```

### Tenant Databases

Tenant databases are created automatically when a tenant is provisioned through
the Admin panel. The tenancy lifecycle:

1. Admin creates a tenant and assigns a domain in the Admin UI.
2. A `TenantCreated` event fires.
3. The tenant pipeline creates the tenant database and runs tenant migrations
   from `database/migrations/tenant/`.

Tenant databases follow the naming pattern: `tenant_<ulid>`.

**Do not create tenant databases manually.** Let the tenancy lifecycle handle
it to ensure migrations run correctly.

### Migrations on Deploy

The schedule node runs both on every boot when `RUN_MIGRATIONS=true`:

```bash
php artisan migrate --force          # central schema
php artisan tenants:migrate --force  # every tenant schema
```

They run on the schedule node because it is the only singleton:
`tenants:migrate` takes no lock, so replicated app nodes would race each other.
Staging runs every migration before production does. If a migration fails, the
container exits instead of starting the scheduler on a half-migrated schema,
and Coolify reports the failed deploy.

---

## Multi-Tenancy and Domain Routing

`APP_DOMAIN` is the central domain. The tenancy middleware compares the
incoming request host against `config('tenancy.central_domains')`, which is
derived from `APP_DOMAIN`.

- Requests to `APP_DOMAIN` → Admin and central routes. `/` is the AMS welcome
  page, or the IDEAL.10 Site home once the domain is in `APP_SITE_DOMAINS`.
- Requests to `*.APP_DOMAIN` subdomains → tenant Office (`/office/...`) and
  Counter (`/`) routes.

In Coolify, all tenant subdomains must route to the same application. The
typical approach is a wildcard DNS record (`*.ams.example.com → <server IP>`)
and a wildcard domain configured in the Coolify application, with the proxy
(Traefik) forwarding all matching requests to the AMS container.

Configure in Coolify:

- Primary domain: `ams.example.com`
- Additional domain: `*.ams.example.com` (wildcard)

Both must point to the same Coolify application/service.

---

## PHP Configuration

The production `php.ini` override lives at `docker/deploy/php.ini`. Notable
settings:

```ini
post_max_size=1G
upload_max_filesize=1G
opcache.enable=1
opcache.validate_timestamps=0       # Never revalidate in production
opcache.memory_consumption=256
opcache.max_accelerated_files=20000
```

`opcache.validate_timestamps=0` means PHP will not check for file changes at
runtime. This is intentional in a container environment where the code is baked
into the image. Do not enable it in production unless you are bind-mounting
code.

---

## Storage

`/app/storage` holds uploads, generated documents and each tenant's files
(stancl's `FilesystemTenancyBootstrapper` suffixes it per tenant). With several
app replicas, a file written by one node must be readable by the others, so
mount **one persistent volume at `/app/storage` on every app replica and on the
schedule node**. On boot, `base.sh` creates the directories Laravel expects
inside it and the `public/storage` symlink.

A shared volume assumes all nodes run on one Coolify host. Spreading nodes
across hosts would require moving uploads to S3-compatible storage.

---

## Queue Workers

Queue workers pick up jobs dispatched by tenant operations:

- mass invoice generation;
- mass account statement generation;
- DFU data imports;
- tenant database provisioning (in production pipelines).

Default queue worker config:

```sh
php artisan queue:work --timeout=10850 --sleep=3 --tries=3
```

What AMS sends Financiero has its own queue and worker, so none of the above holds it
back (see [the bridge](financiero-bridge.md#posting-log)). Without this worker nothing
reaches Financiero:

```sh
php artisan queue:work --queue=financiero --timeout=60 --sleep=1 --tries=1
```

The mass-generation and import jobs declare a 10800s `$timeout`, are
`ShouldBeUnique` and run with `$tries = 1` (a retry would restart from scratch and
duplicate documents). A connection's `retry_after` must stay above the longest job
timeout, otherwise a second worker re-runs a job that is still running. The Redis
connections read it from `REDIS_QUEUE_RETRY_AFTER` (default `11000`).

Adjust `--tries` and `--timeout` based on the longest expected job. Mass
generation jobs can take several minutes for large tenants.

For a fresh queue failure, jobs are retried up to `--tries` times and then
moved to the failed jobs table. Monitor with:

```bash
php artisan queue:failed
php artisan queue:retry all
```

### Empty the Queues Before a Deploy

A new container stops the workers of the old one, and a general job still running after 60
seconds is killed. It stays reserved and only runs again after `REDIS_QUEUE_RETRY_AFTER`,
about three hours later. So, before every production deploy, close AMS and empty **both**
queues from an app node:

```bash
php artisan down --retry=60 --secret=A_LONG_VALUE
php -d memory_limit=2G artisan queue:work --queue=default --stop-when-empty --force --tries=3 --timeout=10850
php artisan queue:work --queue=financiero --stop-when-empty --force --tries=1 --timeout=60
php artisan queue:monitor redis:default,redis:financiero
```

- One command per queue: a job sent to Financiero is never tried a second time by the queue.
- `--force` is needed because workers take no jobs during maintenance.
- Repeat them until `default` is at `0`. What another worker is running also counts: wait for it.
- `financiero` may keep what waits for its next try while a Financiero does not answer. It
  is safe to go on: those postings are in the tenant's database and the scheduler queues
  again any that is lost.

Open again with `php artisan up` once the deploy and its checks end.

---

## Post-Deploy Checklist

After every production deploy:

- [ ] Confirm `APP_ENV=production` and `APP_DEBUG=false`.
- [ ] Confirm `APP_DOMAIN` matches the actual central domain exactly (no
  trailing slash, no scheme).
- [ ] Confirm `CACHE_DRIVER`, `SESSION_DRIVER` and `QUEUE_CONNECTION` are
  `redis`.
- [ ] Confirm the schedule node logged its migrations and is running (one
  instance only).
- [ ] Confirm every app replica is healthy (`/up`) and its `queue` and `bridge`
  workers are running.
- [ ] Run `php artisan inertia:check-ssr` on an app node.
- [ ] Only in the release that turns the Financiero posting log on for everyone: with the
  queue drained, run `treasury:backfill-financiero-postings` once, after the migrations
  and before traffic and workers return. A settlement restored before it would be sent as
  if it had never been booked.
- [ ] Only in the release that charges documents in whole pesos, after the backfill above
  and before Financiero's release: run `treasury:freeze-document-amounts --dry-run`,
  review the list with treasury, run it without `--dry-run`, and have staff annul and
  issue again the documents it left alone.
- [ ] Before deploying a Financiero that speaks the bridge contract: an entity that charges
  the receipt fee needs concept 35 with its account. Without it, that entity's messages
  stop at the first voucher that charges it. Once it is deployed, `financiero:doctor`
  names every missing account.
- [ ] After deploying Financiero: sign in to it once per entity, so its migrations run.
- [ ] Run `financiero:doctor`: no line says `falla`. It also tells whether the `bridge`
  worker and the scheduler are alive.
- [ ] After restoring AMS or Financiero from a backup: run `financiero:compare` before
  anybody issues or collects anything (see [the runbook](financiero-bridge.md#runbook)).
- [ ] Only with the user's yes for that entity: `financiero:past-data-report --out=<file>`,
  and then the repairs staff approve.
- [ ] Verify Admin login at `https://APP_DOMAIN/admin/login`.
- [ ] Verify tenant login at `https://<tenant-subdomain>.APP_DOMAIN/login`.
- [ ] Verify a PDF download completes (dompdf, with the built-in
  Arial/Helvetica PDF fonts; no system fonts are needed).
- [ ] Confirm `TELESCOPE_ENABLED=false` unless actively debugging.

---

## First-Time Setup Sequence

1. Start infrastructure (MariaDB, Valkey/Redis, Soketi).
2. Create the Coolify stack from `docker/deploy/compose.yaml` with the
   environment's variables and the shared storage volume.
3. Start the **schedule** node: it caches config and runs the central
   migrations.
4. Start the **app** replicas and wait for `/up`.
5. Create the admin user from an app node:
   `php artisan app:create-admin-user {name} {username} {password}`.
6. Log in to Admin and create the first tenant and domain. Its entity is
   created with it, active and with both portals on; adjust it at
   `/admin/entities` (portal web routes answer 404 without an active entity).
7. Verify tenant provisioning created the tenant database.
8. Verify Office and Counter routes are accessible under the tenant subdomain.

---

## Release Flow

`.github/workflows/deploy.yml` builds each commit once and promotes the same
images. Every image is tagged `sha-<commit>`; `:staging` and `:production` are
floating tags that Coolify pulls and CI moves with
`docker buildx imagetools create`, which copies the manifest without
rebuilding.

| Trigger | Result |
|---|---|
| Push to `main` | Build `ams-app` and `ams-schedule` as `sha-<commit>`, point `:staging` at them, trigger the Coolify staging deploy |
| Push a `YYYY.M.N` tag | The tagged commit must be on `main` and already built. Run the tests and, only if they pass, point `:production` and `:<tag>` at its images, trigger the Coolify production deploy |
| Manual run (`environment`, `ref`) | Redeploy or roll back any commit. For staging, a branch that was never built is built first (branch preview). For production, only built commits from `main` are accepted |

The test suite runs only for release tags. Branches, pull requests and staging
deploys do not run it, and neither do manual runs, so run the tests locally
before merging.

To release: merge to `main`, check staging, then tag that commit:

```bash
git tag -a 2026.11.0 <commit> -m "2026.11.0" && git push origin 2026.11.0
```

Releases use calver: `YYYY.M.N`, where `N` counts releases within the month
starting at 0 (no zero-padding). The workflow only accepts tags of that shape,
so the legacy `v0.1.x` tags can never trigger a promotion.

The GitHub plan has no protected environments, so pushing the tag is the
approval step.

To **roll back**, run the Deploy workflow manually with the previous tag or
commit. Rolling back moves the images only. Migrations are not reversed, so
keep migrations backward compatible with the previous release.

Coolify is triggered through `/api/v1/deploy?tag=<coolify tag>`. The tags come
from the repository variables `COOLIFY_STAGING_TAG` and
`COOLIFY_PRODUCTION_TAG`, neither of which has a default. While
`COOLIFY_STAGING_TAG` is unset, a push to `main` builds and tags the images but
does not redeploy staging. While `COOLIFY_PRODUCTION_TAG` is unset, a promotion
moves `:production` without redeploying anything.
