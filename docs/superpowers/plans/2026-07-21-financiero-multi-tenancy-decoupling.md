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

### Additional anti-patterns found (follow-up scan)

A second pass specifically hunting for multi-tenancy-breaking patterns beyond DB/URL/storage found two categories:

**In scope for this plan (folded into Phases 0/4 below):**
- **Tenant resolution cached in `$_SESSION['codigo_dominio']`**, not resolved fresh per request (`Librerias/core/Helpers.php:25-49`, `obtenerCodigoDominioAux()`). Harmless under classic one-process-per-request PHP-FPM, but a cross-tenant data-leak risk under the load-balanced/persistent-worker deployment this plan is aiming for — a request could reuse another tenant's cached resolution. Fixed by Phase 0's `App\Tenancy` design (see correction below).
- **Predictable, non-tenant-scoped temp/report filenames that collide under concurrent load** — not just "wrong path" (already covered by the storage blast-radius finding) but an active race condition: `sys_get_temp_dir() . '/ACTA_INICIO_' . $contratista . '.docx'` and `..._Minuta_...` in `presupuesto_ccpet/registroContrato/controllers/registroActaInicio_controller.php:133-134` and `registroMinuta_controller.php:127-128` (two concurrent requests for the same contractor name overwrite each other's file mid-generation); ~10+ `fopen($namearch, "w+")` sites writing fixed-name `archivos/FORMATO_*.csv` reports in `ccp-informescgr.php` (2413 lines, repeated pattern) and `ccp-reportescuipo2022*.php`; session-user-scoped but still-colliding uploads in `adm-interfaz.php`/`adm-addusuario.php` (`informacion/temp/us$usersave/` + raw uploaded filename, no dedup on concurrent same-name uploads).

**Out of scope for this plan — flagged for a separate follow-up plan:**
- **Hardcoded `WHERE municipio=1` (or `municipio='1'`) directly in ~40 SQL queries** across budget/execution modules (e.g. `ccp-ejecucionpresupuestal2022.php`, `ccp-ejecucioningresos.php`, `ccp-ejecucionpresupuestalcuipo.php`). This is business logic hardcoding a single tenant's row ID, not an environment/infra concern — needs its own per-file audit to confirm whether `municipio` is meant to vary within a tenant's own DB (likely, given each tenant gets a dedicated DB per this plan) or was simply never parameterized.
- **Hardcoded municipality identity in PDF/legal-notice output**: literal "MUNICIPIO DE CUBARRAL - META", "Alcaldía de Cubarral", "Cubarraleños", and a hardcoded NIT ("Nit 89654321") baked into ~25 files (`pdfcitacion2.php`, `pdfcitacion3.php`, `balance.php`, `facturapdfspcubarral.php`, and others across the ~267 PDF-generation scripts). These need to read from the `configbasica` table (already the pattern used for e.g. email addresses) instead of hardcoded strings.
- **`date_default_timezone_set("America/Bogota")` hardcoded ~2,880 times** across nearly every file. Likely low-risk in practice (all current/likely tenants are Colombian municipalities in the same timezone) but noted in case a future tenant spans a different timezone.

These three are content/business-logic hardcoding, not infrastructure — they don't block Phases 0-5 below, but **true multi-tenant correctness isn't achieved until they're addressed too**. Recommend writing a separate plan for a per-file audit once a second real tenant is being onboarded.

### Additional anti-patterns found (round 2: cookies/sessions/requests/routing)

A third pass targeting cookies, session mechanics, request/response handling, and routing found:

**In scope for this plan (folded into Phases 0/2/3 below):**
- **No session cookie scoping anywhere**: grep found zero `session_name()`, `session_set_cookie_params()`, or `session_save_path()` calls in the whole tree — every `session_start()` (70+ call sites, canonical one at `Librerias/core/Helpers.php:15`) runs on PHP defaults (`PHPSESSID`, no `cookie_domain`). Combined with the already-known `$_SESSION['codigo_dominio']` caching, this means nothing at the transport layer stops a session cookie from being reused across tenant domains if they ever share a parent domain/CDN — today mitigated only by tenants being on fully separate domains. Phase 0/2 should have `App\Tenancy` (or a thin `App\Session` companion) set an explicit, tenant-aware `session_name()`/cookie scope when it stands up, not rely on domain separation alone.
- **Another undocumented `HTTP_HOST`-parsing duplicate**: `ams/Helpers.php:50`, `ams_current_tenant_subdomain()` (`return explode('.', $_SERVER['HTTP_HOST'])[0];`) independently re-derives the tenant subdomain, feeding `ams_tenant_host()` → `ams_api()` → `ams_embed_base_url()`. Add this to Phase 0's call-site swap list alongside `Helpers.php`/`TinymceImagenes.php` — it should read from `App\Request`/`App\Tenancy` instead of re-parsing `HTTP_HOST` itself.
- **Proxy-aware protocol check undermined by unvalidated host**: `Librerias/core/Helpers.php:10-11` correctly checks `HTTP_X_FORWARDED_PROTO` for scheme, but still builds the `URL` constant from raw, unvalidated `$_SERVER['HTTP_HOST']` — behind a reverse proxy this can be the proxy's internal address rather than the tenant's public hostname. `App\Request::host()` (Phase 0) should resolve host the same trust-aware way scheme already is (e.g. prefer a trusted `X-Forwarded-Host` only from known proxy IPs, falling back to `HTTP_HOST`), not just copy the existing behavior forward.
- **More independent `DOCUMENT_ROOT.'/financiero/'` duplicates beyond `dirs.php:2`**: `FunctionsAux/acti-funciones.php`, `FunctionsAux/ccp-funciones.php`, and `FunctionsAux/presu-funciones.php` each independently do `include_once($_SERVER['DOCUMENT_ROOT'].'/financiero/dirs.php')`. Fixing `dirs.php:2` alone (as originally scoped in Phase 3) is not sufficient — these three files hardcode the same `/financiero/` deployment-path assumption to even *reach* `dirs.php` in the first place, and need the same relative-to-`__DIR__` fix.
- **4 files with dead hardcoded `http://servidor/financiero/...` links**: `plan-tareasasignar.php:186`, `plan-tipotareas.php:143`, `plan-tareasresponder.php:167`, `plan-tiporadicacionvv.php:143` (all `document.location.href` JS redirects to a literal unreachable placeholder domain, `servidor` = Spanish for "server"). Already broken today; worth a one-line fix alongside Phase 3's path audit since they're in the same file family.
- **`.htaccess` verified clean on the multi-tenancy axis**: no `RewriteCond %{HTTP_HOST}`/domain-based rewriting present — it's a straightforward extensionless-URL → same-named `.php` file mapper with `index.php?url=$1` only as the 404 catch-all (confirmed by direct read). No routing changes needed here; the routing risk is entirely in the `DOCUMENT_ROOT`/`ROOT_PATH` path-construction layer already covered above and in Phase 3.

**Out of scope for this plan — flagged for the same separate follow-up as the business-data findings:**
- **Global admin bypass**: `Controladores/Auth/Login.php:37` — `if($estado == "S" || $request['id'] == 1)` lets user ID 1 log in regardless of active-status, in *any* tenant's DB (verified by direct read). Not a multi-tenancy architecture issue per se, but compounds under real multi-tenancy since "user ID 1" exists in every tenant's DB by construction. Security bug, needs its own fix independent of this plan.
- **No CSRF protection** anywhere in the app (confirmed: zero matches for `csrf`/`_token` outside of the unrelated `ams_service_token()` bridge auth). Pre-existing gap, not introduced or fixed by multi-tenancy work.
- **Weak password hashing**: `LoginModel.php:24-27` migrates plaintext passwords to SHA256 (not bcrypt/Argon2) on first login. Pre-existing, orthogonal to tenancy.

## Phase 0 — Foundation: centralized, autoloaded service classes (`App\`)

Add a new PSR-4 namespace, `App\` → new `App/` directory, alongside the existing `AMS\` → `ams/` autoload entry in `composer.json`.

Classes to introduce (each a single, obvious place to get that concern — no other code should read `$_SERVER`/hardcode paths/build DB connections directly once this lands):

- **`App\Request`** — wraps `$_SERVER`. Single implementation of proxy-aware scheme detection (`isSecure()`), plus `host()`, `baseUrl()`, `requestUri()`. Replaces `Helpers.php`'s inline `URL` construction and `TinymceImagenes.php`'s duplicate/non-proxy-aware check.
- **`App\Tenancy`** — tenant resolver. Depends on `App\Request` (to read the host) and `App\CentralDatabase`. Exposes `current(): Tenant` (domain, DB credentials, active flag), resolved fresh on every request and cached only for the lifetime of that request (e.g. a static property scoped to the request) — **not** persisted in `$_SESSION`. This deliberately replaces `Helpers.php`'s existing `$_SESSION['codigo_dominio']` caching (see "Additional anti-patterns found" above): session-level caching is harmless under today's one-process-per-request PHP-FPM, but becomes a cross-tenant data-leak risk under the load-balanced/persistent-worker deployment this plan targets, since a stale session could carry one tenant's resolution into another tenant's request on a shared worker.
- **`App\CentralDatabase`** — owns the connection to financiero's new dedicated central DB (tenant registry), reading `CENTRAL_DB_*` from `.env` via the existing phpdotenv setup (same pattern as `ams_load_env()`).
- **`App\Storage`** — Laravel-`Storage`-facade-style API (`App\Storage::disk($tenant)->put($path, $contents)`, `->get($path)`, `->exists($path)`, `->url($path)`, `->delete($path)`). Each tenant gets its own disk root (e.g. `storage/tenants/{tenant-domain}/...`, itself decoupled from `DOCUMENT_ROOT`/deployment-folder assumptions per Phase 3). Crucially: `->url($path)` does **not** return a direct webroot/filesystem URL — it returns a route through financiero itself (a thin "serve this tenant file" endpoint that checks the current tenant context before streaming the file), so tenant files are never reachable by guessing a static path. This is the abstraction that replaces the 273 files' worth of ad hoc `archivos/`, `documentos/`, `adjuntos/` handling — but per the blast-radius note above, migrating those 273 call sites onto it is its own incremental effort (see Phase 4), not part of standing the class up.
- AMS-facing concerns (`ams_api()`, `ams_tenant_host()`, `ams_embed_base_url()` in `ams/Helpers.php`) are updated to depend on `App\Request`/`App\Tenancy` instead of reading `$_SERVER['HTTP_HOST']` directly — one tenant-resolution source of truth shared by both the legacy bridge and new code.

This phase ships the classes and swaps in the small, low-risk call sites first (`Librerias/core/Helpers.php`, `Controladores/General/TinymceImagenes.php`, and `ams/Helpers.php:50`'s `ams_current_tenant_subdomain()` — see "Additional anti-patterns found (round 2)" above) as a low-risk proof the abstraction works, before tenancy/DB rewiring and the larger storage migration begin.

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
- Apply the same fix to `FunctionsAux/acti-funciones.php`, `FunctionsAux/ccp-funciones.php`, and `FunctionsAux/presu-funciones.php` — each independently does `include_once($_SERVER['DOCUMENT_ROOT'].'/financiero/dirs.php')`, so fixing `dirs.php:2` alone does not fix the `/financiero/` assumption; these three re-hardcode it one level up, just to reach `dirs.php` at all.
- Audit the ~2-4 files each referencing `ROOT_PATH`/`MODELS_PATH`/`CONTROLLERS_PATH`/`VENDOR_PATH` (small, per blast-radius findings) for other implicit folder-name assumptions.
- Clean up the 4 dead hardcoded `http://servidor/financiero/...` links (`plan-tareasasignar.php:186`, `plan-tipotareas.php:143`, `plan-tareasresponder.php:167`, `plan-tiporadicacionvv.php:143`) — already-broken placeholder redirects, low effort, same file family as the path audit.
- Leave `adm-backups.php`'s Windows-path/client-literal alone beyond the `mysqli_connect` fix above — dead/legacy admin tooling, out of scope for path work.

## Phase 4 — Storage facade rollout (largest phase — plan as its own incremental migration)

- Stand up `App\Storage` (Phase 0) against a first, narrow slice — pick one storage "bucket" family (e.g. `archivos/`) as the pilot, build its tenant-scoped disk, and the file-serving route, and migrate only that family's call sites.
- Repeat per bucket family (`adjuntos/`, `documentos/*` variants, `backups/`, `informacion/*`) as separate, reviewable chunks — each needs the owning feature area's developer to confirm path/casing assumptions before cutover (per blast-radius note: casing is inconsistent, so this isn't a safe mechanical find/replace).
- Do not attempt a single sweep across all 273 files; track progress bucket-by-bucket.
- **Concurrency-safety requirement, not just relocation**: several call sites in scope generate temp/report files with predictable, collision-prone names — `sys_get_temp_dir() . '/ACTA_INICIO_' . $contratista . '.docx'` (`registroActaInicio_controller.php:133-134`, `registroMinuta_controller.php:127-128`), fixed-name `archivos/FORMATO_*.csv` report writes (`ccp-informescgr.php`, `ccp-reportescuipo2022*.php`), and `informacion/temp/us$usersave/` uploads keyed only by user ID (`adm-interfaz.php`, `adm-addusuario.php`). When these buckets are migrated onto `App\Storage`, replace the predictable name with a UUID (or tenant+request-scoped) filename as part of the cutover — two concurrent requests must never be able to write the same path, tenant-scoping alone doesn't fix same-tenant concurrent collisions.

## Phase 5 — Dotenv, compose, and dead-code removal

- `.env`/`.env.example`: add `CENTRAL_DB_HOST`, `CENTRAL_DB_PORT`, `CENTRAL_DB_DATABASE`, `CENTRAL_DB_USERNAME`, `CENTRAL_DB_PASSWORD` alongside the existing AMS-bridge vars. No per-tenant DB vars go in `.env` — those live only in the `tenants` table.
- `compose.yaml`: change the `financiero` service's `environment:` block from baked-in per-tenant `DB_*` vars to the new `CENTRAL_DB_*` vars — the service becomes tenant-agnostic and can be scaled (replicas behind a load balancer), since tenant resolution now happens per-request via `App\Tenancy`, not per-container config.
- Once Phases 2-4 have proven stable: remove `zxy.inc.php`'s primary role and the dormant `inizxy.txt`/`Librerias/core/bases/*` mechanism (confirm truly unused first).

## Phase 6 blast-radius findings — hand-bundled dependencies (PHP + JS)

A dedicated scan for manually-vendored third-party libraries (committed directly into the repo instead of via Composer/npm) found, verified by direct reads/greps/`git ls-files`. Not strictly a multi-tenancy blocker like Phases 0-5 — this is a separate dependency-hygiene workstream, included here at the user's request:

**PHP:**
- **`PHPWord/`** (337 tracked files, vanilla upstream PHPOffice/PHPWord, own internal `composer.json` naming itself `phpoffice/phpword`) — only **2 real call sites**, both `require_once '../../../PHPWord/src/PhpWord/Autoloader.php'` in `registroActaInicio_controller.php`/`registroMinuta_controller.php`. Not in root `composer.json` despite `phpoffice/phpspreadsheet` (a sibling PHPOffice package) already being properly Composer-managed there.
- **`PhpWord1/`** (325 tracked files, same library, older/alternate copy) — **0 call sites found anywhere in the tree** (confirmed via grep). Fully dead code.
- **Nested `composer.json` files**: besides the root, `Librerias/composer.json` (requires `picqer/php-barcode-generator`) and `archivosfacsp/composer.json` (requires `illuminate/database`) exist as independent, un-consolidated dependency manifests within the same single-deployable app — no monorepo tooling is in use, so this fragments what should be one dependency graph.

**JS (all confirmed via `git ls-files` — genuinely committed, not gitignored build output):**
- **`sweetalert2/`** (v11.1.10, dist-only) — **905 files** reference it via `<script src="sweetalert2/dist/...">` (confirmed by grep count).
- **`xlsx/`** (SheetJS, dist-only, no version string, old build) — **352 files** reference it.
- **`file-saver/`** (v2.0.5) — **16 files** reference it.
- **`Librerias/vue/`** — a hand-bundled bundle of **Vue.js v2.5.16** (2018-era, very outdated), **Axios v1.15.0** (current), and **jsPDF v2.1.1** together in one directory — **~700 files** reference `Librerias/vue/vue.min.js` (confirmed via grep).
- **`Librerias/vue3/`** — Vue 3.2.33 with a full npm-package-shaped structure (own `package.json`) dropped in wholesale — **~16 files** reference it (confirmed via grep), suggesting a newer parallel stack alongside the Vue 2 one.
- **`node_modules/`** itself is fully git-tracked (611 files, confirmed via `git ls-files node_modules`) rather than gitignored — root `package.json` only declares `read-excel-file`, so everything else under `node_modules/` either arrived via its transitive deps or was manually placed.
- **No bundler**: confirmed no `vite.config.*`/`webpack.config.*` at the repo root — every JS library above is loaded via raw `<script src="...">` tags pointing at hand-committed `dist/` files, not built/bundled.

**Assessment:** this is a large surface (sweetalert2 + xlsx + Librerias/vue alone touch the large majority of the ~600+ page-scripts in the app, with heavy file overlap — most pages load 2-3 of these together), same shape as the Phase 4 storage migration: cannot be a single sweep, needs incremental per-library rollout.

## Phase 6 — Bundled dependency consolidation (Composer/npm)

Goal: every third-party dependency is installed and versioned via `composer.json`/`package.json`, not hand-copied into the repo. No bundler is introduced in this phase — JS libraries keep loading via `<script src>` tags, just pointed at npm-managed paths (`node_modules/<pkg>/dist/...`) instead of hand-copied top-level directories; that keeps the change to a mechanical path swap per file rather than a build-pipeline rewrite. Introducing a real bundler (Vite, etc.) is a larger, separate initiative worth its own future plan.

- **Low-risk first (PHP)**:
  - Delete `PhpWord1/` outright — confirmed zero call sites, pure dead code.
  - `composer require phpoffice/phpword`, update the 2 call sites in `registroActaInicio_controller.php`/`registroMinuta_controller.php` to use the Composer autoloader instead of `require_once '../../../PHPWord/src/PhpWord/Autoloader.php'`, then delete `PHPWord/`.
  - Consolidate `Librerias/composer.json` (`picqer/php-barcode-generator`) and `archivosfacsp/composer.json` (`illuminate/database`, already a root dependency) into the root `composer.json`; delete the nested manifests once their packages resolve correctly from the single root `vendor/`.
- **`node_modules/` hygiene**: add `node_modules/` to `.gitignore`, commit `package-lock.json` (already present) so `npm install` is reproducible, and strip the currently-tracked 611 files from git history going forward (new commits only — no history rewrite).
- **JS libraries, one at a time, same incremental discipline as Phase 4** (pick one, migrate its call sites, verify, move on — do not attempt all four in one PR):
  1. `file-saver` first (smallest blast radius, 16 files) as the proof-of-pattern: `npm install file-saver`, swap `file-saver/dist/FileSaver.min.js` → `node_modules/file-saver/dist/FileSaver.min.js` in those 16 files, delete `file-saver/`.
  2. `sweetalert2` (905 files) and `xlsx` (352 files) next — same mechanical `<script src>` path swap, but each needs a scripted find/replace plus a manual spot-check pass given the file count (not a hand-edit).
  3. `Librerias/vue` last and most carefully — it's 3 distinct libraries bundled together (Vue 2.5.16, Axios, jsPDF) and the highest blast radius (~700 files); split into 3 separate npm installs (`vue@2`, `axios`, `jspdf`) so each can be swapped and verified independently rather than as one atomic change. Leave the Vue 2 → Vue 3 upgrade itself out of scope — this phase only changes *how* the current version is delivered, not which version. Clarify with whoever owns `Librerias/vue3/` (~16 files) whether it's an intentional parallel newer stack (in which case it also gets migrated to `npm install vue@3`) or an abandoned experiment (in which case it's dead code like `PhpWord1/`).
- Each library swap needs sign-off/smoke test from whoever owns the affected pages, per the same rationale as Phase 4's storage migration — a bad path swap silently breaks a page's JS with no PHP-level error.

## Verification (no automated test suite — manual smoke tests)

- `php -l` on every touched file before each commit.
- Manual smoke test against the `demo` tenant: a page reading via mysqli (`comun.inc`), a page via PDO (`Conexion.php`), and the page using Capsule (`inve-gestioninventarioentrada1.php`) — confirm each resolves the correct tenant DB.
- Confirm `App\Request::baseUrl()`/`isSecure()` produce correct results both direct and behind a reverse proxy (simulate via `X-Forwarded-Proto: https` header) — this was the original motivating bug class, so it needs explicit proxy-simulated testing.
- Storage: for each migrated bucket family, confirm upload, retrieval via the app-served route (not a guessable static URL), and that one tenant cannot read another tenant's files via the same route with a different tenant context.
- Multi-tenant isolation check (DB): add a second row to the registry pointing at a different DB, confirm requests to each host land on the correct DB.
- Session-caching regression check: with two tenant domains configured, issue interleaved requests (tenant A, then tenant B, then tenant A again) reusing the same session/cookie jar where possible, confirm `App\Tenancy::current()` never returns a stale tenant from a prior request.
- Session-cookie scoping check: confirm session cookies set for tenant A are not accepted/reused on tenant B's domain (verifies the new `session_name()`/cookie-scope work, not just the `App\Tenancy` resolution fix).
- Permission/navigation-cache check: log in on tenant A, then (simulating the session-crossing scenario above) confirm `$_SESSION['navegacion']`/`opciones`/`opciones_permisos` are never served to a request resolved against tenant B — these are cached per-login today and must be re-derived, not just the tenant DB pointer.
- Concurrency check: fire concurrent requests generating the same report/document (same contractor name or report type) across two tenants, confirm no file overwrite/cross-read occurs once migrated onto `App\Storage` (Phase 4).
- Failure-path check: central DB unreachable, unknown domain, tenant `active=false` — confirm sane error behavior rather than a silent wrong-tenant connection.
- Docker: rebuild/restart the `financiero` compose service with the new env vars and confirm boot + one full request cycle before removing old fallback code.
- Load-balancing smoke test: run two replicas of the `financiero` service with identical env vars, confirm both serve the same tenant identically.
- Dependency migration check (Phase 6): after each library swap, load a representative page in-browser and confirm no 404s/console errors for the new `node_modules/`-sourced script path, and that the feature relying on it (e.g. a SweetAlert2 confirm dialog, an Excel export) still works end-to-end — a broken `<script src>` path fails silently with no PHP-level error.

## Critical files

- `composer.json` — new `App\` PSR-4 autoload entry
- `App/Request.php`, `App/Tenancy.php`, `App/CentralDatabase.php`, `App/Storage.php` (new)
- `docker/dev/financiero/src/zxy.inc.php` (gitignored locally — untracked config file, expected)
- `docker/dev/financiero/src/comun.inc`
- `docker/dev/financiero/src/Librerias/core/Helpers.php`
- `docker/dev/financiero/src/Librerias/core/Conexion.php`
- `docker/dev/financiero/src/conexion.php`
- `docker/dev/financiero/src/dirs.php`
- `docker/dev/financiero/src/Controladores/General/TinymceImagenes.php`
- `docker/dev/financiero/src/adm-backups.php`, `adm-restore.php`
- `docker/dev/financiero/src/ams/Helpers.php` (tenant/request resolution reused for consistency)
- `compose.yaml` (AMS) — `financiero` service env vars
- `docker/dev/financiero/src/presupuesto_ccpet/registroContrato/controllers/registroActaInicio_controller.php`, `registroMinuta_controller.php` (predictable temp filenames)
- `docker/dev/financiero/src/ccp-informescgr.php`, `ccp-reportescuipo2022*.php` (fixed-name shared report writes)
- `docker/dev/financiero/src/adm-interfaz.php`, `adm-addusuario.php` (session-scoped but collision-prone upload paths)
- `docker/dev/financiero/src/FunctionsAux/acti-funciones.php`, `ccp-funciones.php`, `presu-funciones.php` (duplicate `DOCUMENT_ROOT.'/financiero/'` hardcoding)
- `docker/dev/financiero/src/ams/Helpers.php:50` (`ams_current_tenant_subdomain()` — duplicate `HTTP_HOST` parsing)
- `docker/dev/financiero/src/composer.json`, `Librerias/composer.json`, `archivosfacsp/composer.json`, `package.json`, `.gitignore` (Phase 6 dependency consolidation)
- `docker/dev/financiero/src/PHPWord/`, `PhpWord1/`, `sweetalert2/`, `xlsx/`, `file-saver/`, `Librerias/vue/`, `Librerias/vue3/` (hand-bundled dependencies to migrate/remove — Phase 6)

## Out of scope — tracked for a separate follow-up plan

- ~40 hardcoded `WHERE municipio=1` SQL filters in budget/execution modules (e.g. `ccp-ejecucionpresupuestal2022.php`, `ccp-ejecucioningresos.php`, `ccp-ejecucionpresupuestalcuipo.php`)
- ~25 files with hardcoded "Cubarral" municipality name/NIT in PDF/legal-notice output (e.g. `pdfcitacion2.php`, `pdfcitacion3.php`, `balance.php`, `facturapdfspcubarral.php`)
- ~2,880 hardcoded `date_default_timezone_set("America/Bogota")` calls (low risk, noted for completeness)
- Global admin bypass in `Controladores/Auth/Login.php:37` (`$request['id'] == 1` skips the active-status check)
- No CSRF protection anywhere in the app
- Weak SHA256 password hashing in `Modelos/Auth/LoginModel.php:24-27` (not bcrypt/Argon2)

These are business-logic/content/security hardening items, not environment/infra concerns, and don't block Phases 0-5 above — but true multi-tenant correctness (and general security posture) isn't complete until they're addressed in their own audit.
