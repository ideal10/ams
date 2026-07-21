# Financiero multi-tenancy & deployment decoupling

## Context

Financiero's environment-facing code has grown by duplication rather than abstraction: DB connectivity alone has three parallel mechanisms (`zxy.inc.php`/`funcion_empalme()`, `Librerias/core/Conexion.php`, `conexion.php`), and proxy-aware URL/scheme detection is reimplemented independently in a couple of places (`Librerias/core/Helpers.php:10-11` is the canonical spot, but `Controladores/General/TinymceImagenes.php:23` duplicates it with a non-proxy-aware variant). The deeper problem: **nothing in financiero has a single, authoritative place to ask "what tenant am I, what's my real URL, what's my central DB, how do I reach AMS, where do I read/write files."** Each concern gets rediscovered ad hoc from raw `$_SERVER` superglobals or hardcoded paths at whatever call site needs it.

Containerizing financiero for real (single/load-balanced deployment behind a proxy, one codebase serving many tenants from a central DB) means these environment-facing concerns need to go through one small set of centralized, autoloaded service classes under a new `App\` namespace — not more scattered fixes. This is the standard new financiero code should be held to going forward.

**Decisions confirmed with the user:**
- The central DB is a **separate, dedicated** database for financiero — not folded into AMS's own central DB/instance.
- This is **greenfield** — no production tenant data to migrate yet; build and verify against the local `demo` tenant only.
- `conexion.php`'s Illuminate Capsule Manager bootstrap is **live** (confirmed: `inve-gestioninventarioentrada1.php:4` requires it) — must be rewired, not deleted. (`Controllers/TesoController.php:17`'s reference is dead/commented-out.)
- New shared namespace is **`App\`** (not `Financiero\Support\`) — composer autoload gains `"App\\": "App/"`. Confirmed zero collisions: no existing `namespace App`/`use App\` anywhere in the tree, and the existing `AMS\` (→ `ams/`) namespace is unrelated and stays as-is.
- Path decoupling must go further than just fixing `ROOT_PATH`: file storage needs a **Laravel-`Storage`-facade-style abstraction** with **per-tenant disks/buckets**, where the app itself serves files to users (no direct filesystem/webroot URLs to tenant files) rather than just relocating hardcoded paths.

## Blast-radius findings (informs rollout risk below)

A full-tree search (7,868 PHP/inc files) found:

- **Proxy/scheme/URL `$_SERVER` usage**: contained — `HTTPS`/`HTTP_X_FORWARDED_PROTO`/`HTTP_HOST`/`SCRIPT_NAME` usage is concentrated in `Librerias/core/Helpers.php` (canonical) plus one duplicate (`TinymceImagenes.php`) and some dead commented-out code. ~13-14 files total. **Low risk** — a `Request` facade can realistically replace all live usage in one pass.
- **Direct DB connections outside the known 4 files**: only 2 rogue scripts, `adm-backups.php` and `adm-restore.php` (raw `mysqli_connect` in admin/maintenance tooling). No hidden Capsule/PDO/`DB::` sprawl elsewhere. **Low risk**, easy to flag individually.
- **Filesystem writes/uploads**: **273 files** call `move_uploaded_file`/`file_put_contents`/`fopen`/`fwrite`/`unlink`/`mkdir`/`copy`. Storage locations are informal and inconsistent: `archivos/` (multiple relative-depth variants), `adjuntos/`/`adjuntosn`, `documentos/`/`Documentos`/`DOCUMENTOS`/`documentos_entradas`, `backups/`, `informacion/adjuntos/`, `informacion/calidad_documental/documentos/`. **Moderate-high risk** — casing/depth are inconsistent enough that a blanket path swap would break things; needs an explicit path-mapping table, not a regex sweep, and migration should happen file-group by file-group.
- **Path constants** (`ROOT_PATH`, `MODELS_PATH`, `CONTROLLERS_PATH`, `VENDOR_PATH`, `BASE_URL`): all lightly used (2-14 files each, `BASE_URL` highest at 14). **Low risk.**
- **Namespace collision**: none. `App\` is safe to introduce.

**What to tell other developers:** the DB-connection and URL/scheme consolidation (Phases 1-3 below) touch a small, well-understood set of files (~20 total) and can land quickly. The storage-facade work (Phase 4) is the long pole — 273 files is a large surface, so it should be planned as its own incremental migration (one functional area at a time: uploads first, then reports/backups, etc.), not a single big-bang PR, and needs sign-off from whoever owns those file-generating features before paths change under them.

## Phase 0 — Foundation: centralized, autoloaded service classes (`App\`)

Add a new PSR-4 namespace, `App\` → new `App/` directory, alongside the existing `AMS\` → `ams/` autoload entry in `composer.json`.

Classes to introduce (each a single, obvious place to get that concern — no other code should read `$_SERVER`/hardcode paths/build DB connections directly once this lands):

- **`App\Request`** — wraps `$_SERVER`. Single implementation of proxy-aware scheme detection (`isSecure()`), plus `host()`, `baseUrl()`, `requestUri()`. Replaces `Helpers.php`'s inline `URL` construction and `TinymceImagenes.php`'s duplicate/non-proxy-aware check.
- **`App\Tenancy`** — tenant resolver. Depends on `App\Request` (to read the host) and `App\CentralDatabase`. Exposes `current(): Tenant` (domain, DB credentials, active flag), caches per-request/session.
- **`App\CentralDatabase`** — owns the connection to financiero's new dedicated central DB (tenant registry), reading `CENTRAL_DB_*` from `.env` via the existing phpdotenv setup (same pattern as `ams_load_env()`).
- **`App\Storage`** — Laravel-`Storage`-facade-style API (`App\Storage::disk($tenant)->put($path, $contents)`, `->get($path)`, `->exists($path)`, `->url($path)`, `->delete($path)`). Each tenant gets its own disk root (e.g. `storage/tenants/{tenant-domain}/...`, itself decoupled from `DOCUMENT_ROOT`/deployment-folder assumptions per Phase 3). Crucially: `->url($path)` does **not** return a direct webroot/filesystem URL — it returns a route through financiero itself (a thin "serve this tenant file" endpoint that checks the current tenant context before streaming the file), so tenant files are never reachable by guessing a static path. This is the abstraction that replaces the 273 files' worth of ad hoc `archivos/`, `documentos/`, `adjuntos/` handling — but per the blast-radius note above, migrating those 273 call sites onto it is its own incremental effort (see Phase 4), not part of standing the class up.
- AMS-facing concerns (`ams_api()`, `ams_tenant_host()`, `ams_embed_base_url()` in `ams/Helpers.php`) are updated to depend on `App\Request`/`App\Tenancy` instead of reading `$_SERVER['HTTP_HOST']` directly — one tenant-resolution source of truth shared by both the legacy bridge and new code.

This phase ships the classes and swaps in the small, low-risk call sites first (`Helpers.php`, `TinymceImagenes.php`) as a low-risk proof the abstraction works, before tenancy/DB rewiring and the larger storage migration begin.

## Phase 1 — Central tenant registry + resolution

- New dedicated central DB for financiero, with a `tenants` table: `id`, `domain` (unique — the subdomain label resolved via `Request::host()`), `db_host`, `db_port`, `db_database`, `db_username`, `db_password`, `active` flag, timestamps.
- `App\Tenancy::current()` implements the lookup described above, returning a normalized shape identical to what `baseDatos()`/`datosiniciales()` already produce today (`[db, host, user, password]`), so downstream consumers need no signature changes yet.
- Seed the registry with a single `demo` row pointing at the existing local `demo` tenant DB. Do not touch `zxy.inc.php`, `Conexion.php`, `conexion.php`, or `comun.inc` in this phase — verify the resolver in isolation first.

## Phase 2 — Rewire the 3 connection call-sites onto the new resolver

- `comun.inc`: replace the `zxy.inc.php` require / `obtenerCodigoDominio()` + `inizxy.txt` lookup with a call into `App\Tenancy::current()`; keep `datosiniciales()`'s return shape unchanged so `conectar_v7()`, `db_v8()`, `conectar_Multi()` need no further changes.
- `Librerias/core/Helpers.php`'s `baseDatos()`: same swap. Fold in or delete the duplicate `obtenerCodigoDominioAux()` once confirmed unused.
- `Librerias/core/Conexion.php`: no change needed if `baseDatos()` underneath it is updated — re-verify the PDO connection still works per-tenant; replace the hardcoded `port=3306` with the resolved `db_port`.
- `conexion.php`: rewire its Capsule Manager bootstrap to pull credentials from `App\Tenancy::current()` instead of its current hardcoded fallback (`127.0.0.1:33065` / `sp12deoctubre` / `spid` / `spidsoftware`).
- `adm-backups.php`, `adm-restore.php`: flag to the owning developer(s) — these bypass the standard connection layer entirely with raw `mysqli_connect`; fix alongside or immediately after this phase since they're isolated/easy.
- `zxy.inc.php`/`funcion_empalme()`: retained temporarily as an emergency fallback if the central-DB lookup fails; slated for removal in Phase 5.

## Phase 3 — Path decoupling (deployment-directory independence)

- Fix `dirs.php:2` (`ROOT_PATH = $_SERVER['DOCUMENT_ROOT'].'/financiero/'`) to derive `ROOT_PATH` relative to `__DIR__` instead of assuming the deployment folder is literally named `financiero` under `DOCUMENT_ROOT` — same pattern already proven in `Librerias/core/Helpers.php:9` (`BASE_URL` via `dirname(__DIR__, 2)`).
- Audit the ~2-4 files each referencing `ROOT_PATH`/`MODELS_PATH`/`CONTROLLERS_PATH`/`VENDOR_PATH` (small, per blast-radius findings) for other implicit folder-name assumptions.
- Leave `adm-backups.php`'s Windows-path/client-literal alone beyond the `mysqli_connect` fix above — dead/legacy admin tooling, out of scope for path work.

## Phase 4 — Storage facade rollout (largest phase — plan as its own incremental migration)

- Stand up `App\Storage` (Phase 0) against a first, narrow slice — pick one storage "bucket" family (e.g. `archivos/`) as the pilot, build its tenant-scoped disk, and the file-serving route, and migrate only that family's call sites.
- Repeat per bucket family (`adjuntos/`, `documentos/*` variants, `backups/`, `informacion/*`) as separate, reviewable chunks — each needs the owning feature area's developer to confirm path/casing assumptions before cutover (per blast-radius note: casing is inconsistent, so this isn't a safe mechanical find/replace).
- Do not attempt a single sweep across all 273 files; track progress bucket-by-bucket.

## Phase 5 — Dotenv, compose, and dead-code removal

- `.env`/`.env.example`: add `CENTRAL_DB_HOST`, `CENTRAL_DB_PORT`, `CENTRAL_DB_DATABASE`, `CENTRAL_DB_USERNAME`, `CENTRAL_DB_PASSWORD` alongside the existing AMS-bridge vars. No per-tenant DB vars go in `.env` — those live only in the `tenants` table.
- `compose.yaml`: change the `financiero` service's `environment:` block from baked-in per-tenant `DB_*` vars to the new `CENTRAL_DB_*` vars — the service becomes tenant-agnostic and can be scaled (replicas behind a load balancer), since tenant resolution now happens per-request via `App\Tenancy`, not per-container config.
- Once Phases 2-4 have proven stable: remove `zxy.inc.php`'s primary role and the dormant `inizxy.txt`/`Librerias/core/bases/*` mechanism (confirm truly unused first).

## Verification (no automated test suite — manual smoke tests)

- `php -l` on every touched file before each commit.
- Manual smoke test against the `demo` tenant: a page reading via mysqli (`comun.inc`), a page via PDO (`Conexion.php`), and the page using Capsule (`inve-gestioninventarioentrada1.php`) — confirm each resolves the correct tenant DB.
- Confirm `App\Request::baseUrl()`/`isSecure()` produce correct results both direct and behind a reverse proxy (simulate via `X-Forwarded-Proto: https` header) — this was the original motivating bug class, so it needs explicit proxy-simulated testing.
- Storage: for each migrated bucket family, confirm upload, retrieval via the app-served route (not a guessable static URL), and that one tenant cannot read another tenant's files via the same route with a different tenant context.
- Multi-tenant isolation check (DB): add a second row to the registry pointing at a different DB, confirm requests to each host land on the correct DB.
- Failure-path check: central DB unreachable, unknown domain, tenant `active=false` — confirm sane error behavior rather than a silent wrong-tenant connection.
- Docker: rebuild/restart the `financiero` compose service with the new env vars and confirm boot + one full request cycle before removing old fallback code.
- Load-balancing smoke test: run two replicas of the `financiero` service with identical env vars, confirm both serve the same tenant identically.

## Critical files

- `composer.json` — new `App\` PSR-4 autoload entry
- `App/Request.php`, `App/Tenancy.php`, `App/CentralDatabase.php`, `App/Storage.php` (new)
- `docker/dev/financiero/src/zxy.inc.php`
- `docker/dev/financiero/src/comun.inc`
- `docker/dev/financiero/src/Librerias/core/Helpers.php`
- `docker/dev/financiero/src/Librerias/core/Conexion.php`
- `docker/dev/financiero/src/conexion.php`
- `docker/dev/financiero/src/dirs.php`
- `docker/dev/financiero/src/Controladores/General/TinymceImagenes.php`
- `docker/dev/financiero/src/adm-backups.php`, `adm-restore.php`
- `docker/dev/financiero/src/ams/Helpers.php` (tenant/request resolution reused for consistency)
- `compose.yaml` (AMS) — `financiero` service env vars
