# Deployment

AMS uses a FrankenPHP Docker image and requires three long-running processes:
**web**, **queue worker**, and **scheduler**. All three run from the same image
with different entrypoints. This document covers general deployment and includes
Coolify-specific guidance where it differs from the defaults.

---

## Image Overview

The production Dockerfile lives at `docker/deploy/Dockerfile`. It is a
multi-stage build:

1. **vendor stage** (`php:8.5-fpm-alpine`): installs PHP extensions, Composer
   dependencies, runs `php artisan wayfinder:generate`, installs Node/npm,
   builds frontend assets with `npm run build`.
2. **final stage** (`dunglas/frankenphp:php8.5-alpine`): copies vendor and
   built assets from stage 1, copies source code, caches views with
   `php artisan view:cache`, installs WeasyPrint and Puppeteer/Chromium for
   PDF generation.

The web server is **Caddy** bundled in FrankenPHP
(`docker/deploy/Caddyfile`). `auto_https off` is set — TLS termination is
expected at the reverse-proxy layer (Coolify, Traefik, Nginx, etc.).

---

## Build-Time Environment (`.env.build`)

The Docker build process needs a `.env` file **at build time** for Vite and
Wayfinder generation. This is not the runtime `.env`.

Create `docker/deploy/environments/.env.build` (or configure the build arg in
your CI pipeline) with the variables Vite needs to embed in the JS bundle:

```env
APP_NAME=AMS
APP_ENV=production
APP_URL=https://ams.example.com
APP_DOMAIN=ams.example.com

PUSHER_APP_KEY=your_key_here
PUSHER_HOST=ams.example.com
PUSHER_PORT=6001
PUSHER_SCHEME=http
PUSHER_APP_CLUSTER=

VITE_APP_NAME="${APP_NAME}"
VITE_PUSHER_APP_KEY="${PUSHER_APP_KEY}"
VITE_PUSHER_HOST="${PUSHER_HOST}"
VITE_PUSHER_PORT="${PUSHER_PORT}"
VITE_PUSHER_SCHEME="${PUSHER_SCHEME}"
VITE_PUSHER_APP_CLUSTER="${PUSHER_APP_CLUSTER}"
```

The staging and production environment templates live in
`docker/deploy/environments/`. **Do not commit real secrets** — use Coolify
environment variable injection or a secrets manager instead.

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
| `APP_DOMAIN` | **Bare domain, no scheme:** `ams.example.com` — this is the tenancy central domain. Tenant subdomains are derived from it. |
| `DB_HOST` | MariaDB host |
| `DB_PORT` | `3306` |
| `DB_DATABASE` | Central database name |
| `DB_USERNAME` | Database user |
| `DB_PASSWORD` | Database password |
| `REDIS_HOST` | Valkey/Redis host |
| `REDIS_PASSWORD` | Redis auth (if configured) |
| `REDIS_PORT` | `6379` |

### Strongly Recommended for Production

| Variable | Recommended value |
|---|---|
| `CACHE_DRIVER` | `redis` |
| `QUEUE_CONNECTION` | `redis` |
| `SESSION_DRIVER` | `redis` |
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
| `FINANCIERO_APP_HOST` | Host of the parallel Financiero service |
| `FINANCIERO_APP_SCHEME` | `https` in production |
| `FINANCIERO_DB_HOST` | Financiero database host |
| `FINANCIERO_DB_DATABASE` | Financiero database name |
| `FINANCIERO_DB_USERNAME` | Financiero DB user |
| `FINANCIERO_DB_PASSWORD` | Financiero DB password |

---

## Three Processes

All three processes use the same Docker image and differ only in their
entrypoint command. In Coolify, create three services (or use `docker compose`
with three service definitions).

| Process | Entrypoint | Replicas |
|---|---|---|
| Web | `/entrypoints/app.sh` | 1+ (scale for load) |
| Queue worker | `/entrypoints/queue.sh` | 1+ (scale for throughput) |
| Schedule worker | `/entrypoints/schedule.sh` | **exactly 1** — do not scale |

Each entrypoint calls `base.sh` first, which:

1. ensures the working directory is `/app`;
2. creates the `public/storage` symlink if missing;
3. runs `php artisan config:clear && php artisan config:cache`.

The scheduler runs `php artisan schedule:run` on a loop. Only one instance
should ever run at a time.

### Coolify — Multiple Services from One Image

In Coolify, set up one application with the `docker/deploy/Dockerfile` as the
build source, then create additional **resource-level** services for queue and
scheduler using the same image and overriding the start command:

- **Web:** no command override (uses Dockerfile `ENTRYPOINT`)
- **Queue:** override command with `/entrypoints/queue.sh`
- **Schedule:** override command with `/entrypoints/schedule.sh`

Alternatively, use a Coolify Docker Compose deployment with three services that
share the same built image.

---

## Database Setup

### Central Database

Before first launch, create the central database and run central migrations:

```bash
php artisan migrate --path=database/migrations
```

Create the initial admin user:

```bash
php artisan app:create-admin-user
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

### Migrations After Deploy

After deploying a new release, run:

```bash
# Central schema
php artisan migrate --force

# Tenant schemas (runs migrations for all tenants)
php artisan tenants:migrate --force
```

In Coolify, these can be configured as post-deploy hooks or run manually via
the terminal panel.

---

## Multi-Tenancy and Domain Routing

`APP_DOMAIN` is the central domain. The tenancy middleware compares the
incoming request host against `config('tenancy.central_domains')`, which is
derived from `APP_DOMAIN`.

- Requests to `APP_DOMAIN` → Admin and central routes.
- Requests to `*.APP_DOMAIN` subdomains → tenant Private and Public routes.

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

The `storage/` directory must be writable by the web process. In Docker, it is
inside the container by default.

For persistent uploads across container restarts, mount a volume at
`/app/storage/app`. In Coolify, add a persistent volume for that path.

The entrypoint automatically creates the `public/storage` symlink on startup.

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

---

## Post-Deploy Checklist

After every production deploy:

- [ ] Confirm `APP_ENV=production` and `APP_DEBUG=false`.
- [ ] Confirm `APP_DOMAIN` matches the actual central domain exactly (no
  trailing slash, no scheme).
- [ ] Confirm `QUEUE_CONNECTION=redis` and `SESSION_DRIVER=redis`.
- [ ] Run central migrations: `php artisan migrate --force`.
- [ ] Run tenant migrations: `php artisan tenants:migrate --force`.
- [ ] Confirm queue worker process is running.
- [ ] Confirm scheduler process is running (one instance only).
- [ ] Verify Admin login at `https://APP_DOMAIN/admin/login`.
- [ ] Verify tenant login at `https://<tenant-subdomain>.APP_DOMAIN/login`.
- [ ] Verify a PDF download completes (WeasyPrint/DOMPDF both need correct
  runtime environment).
- [ ] Confirm `TELESCOPE_ENABLED=false` unless actively debugging.

---

## First-Time Setup Sequence

1. Build the Docker image from `docker/deploy/Dockerfile` with the correct
   `.env.build`.
2. Start infrastructure (MariaDB, Valkey/Redis, Soketi).
3. Run the **web** container, which executes `base.sh` and caches config.
4. Run central migrations: `php artisan migrate --force`.
5. Create admin user: `php artisan app:create-admin-user`.
6. Start **queue** and **scheduler** containers.
7. Log in to Admin, create the first tenant and domain.
8. Verify tenant provisioning created the tenant database.
9. Verify Private and Public routes are accessible under the tenant subdomain.

---

## Upgrading

On each release:

1. Build and push the new image.
2. Coolify detects the new image or is triggered by a webhook.
3. Coolify redeploys the web, queue, and scheduler services.
4. `base.sh` clears and rebuilds the config cache on startup.
5. After containers are healthy, run migrations manually or via post-deploy
   hook.

If a release includes schema changes, always run migrations **after** the new
image is live, not before, to avoid running new code against an old schema.
