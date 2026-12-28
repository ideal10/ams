# Plan: one AMS backend for the IDEAL.10 ecosystem

## Resume here

Last updated: 2026-12-28. Current tips, Financiero pins, backups, test results and what is left are kept in one
place, `stack-handoff.md` on `feature/ica-tax` (`git show origin/feature/ica-tax:docs/plans/stack-handoff.md`).
They are not repeated here, so that a restack does not make this file wrong.

- All seven branches are implemented, land dark and are stacked in the order of "Landing order".
- **Open decision still waiting for the user:** whether settlement vouchers get booking cycles in Financiero.

**Reading order:**

1. this file;
2. the plan and handoff of the branch you work on. For the ledger branch both are in `treasury-transaction-interim-log.md`;
3. `ica-tax.md` and `ica-tax-handoff.md` (on `feature/ica-tax`: `git show origin/feature/ica-tax:docs/plans/ica-tax.md`), which hold the whole sequence of workflows;
4. `docs/README.md` for the code's own guides.

Plans of later branches live on those branches; read them with `git show origin/<branch>:docs/plans/<file>`.

## Goal

AMS becomes the single backend for IDEAL.10:

- `ideal-10.com` serves the marketing **Site** and the operator **Admin**.
- Each entity's **Office** (staff) and **Counter** (citizens) are served on `*.webams.co`.
- AMS provides identity for the ecosystem's products, with Financiero first.

The record that ties these together is the **entity**: one central row for every organization IDEAL.10 serves, whether or not it runs AMS.

## Landing order

| # | Branch | Delivers | Plan | State |
|---|---|---|---|---|
| 1 | `feature/entity-portals` | Admin flattened into `app/`; `Private` → `Office`, `Public` → `Counter`; central `entities` with an optional tenant; morph map. Since 2026-12-29 also: the entity's business data and payment settings in its tenant database (`tenant-settings.md`), the Admin command runner, the PDF document kit (`pdf-document-restyle-handoff.md`) and Office on Tailwind and the Ideal 10 stylebook (`office-stylebook-handoff.md`) | `entity-portals.md`, `entity-portals-combined-handoff.md` | implemented. `tenant-settings` lands dark; the rest is always on |
| 2 | `feature/treasury-transaction-interim-log` | Taxpayer account ledger and the Financiero posting log with retries and automatic reversals; the per-tenant feature flags | `treasury-transaction-interim-log.md` | implemented dark; not tried against a real Financiero |
| 3 | `feature/ideal10-site-merge` | ideal-10.com folded in: Site + SSR, the ideal-10 Admin shell, content tables, entity directory, Bootstrap → Tailwind, Financiero's help and publications | `ideal10-site-merge.md` | implemented dark, except the cutover (Phase 7) |
| 4 | `feature/ideal10-oauth-sso` | AMS as the OAuth 2.0 / OIDC identity provider for entity staff across products | `ideal10-oauth-sso.md` | phase 1, the Financiero sign-in and Office sign-in implemented dark |
| 5 | `feature/parties` | One AMS-wide `parties` table for people and organizations, replica of Financiero's `terceros` | `parties.md` | core implemented dark; property tax readers and the review screen not moved yet |
| 6 | `feature/ica-tax` | ICA in AMS from registration to payment, with public filing | `ica-tax.md` | implemented dark. The original work is `archive/ica-tax-original` |
| 7 | `feature/document-management` | The archive, internal audit and quality documents (MIPG) | `document-management.md` | implemented dark; AMS staging deploys it |

`tenant-settings`, `admin-command-runner`, `pdf-document-restyle` and `office-stylebook` are no longer branches of the
stack. Every later branch writes its Office screens on the stylebook from their first commit.

Each branch with a plan also has a `*-handoff.md` (the ledger's is inside its plan).

Entity-portals goes first because Financiero's `main` calls AMS under `/office`, which only that branch serves. The
ledger's migrations (2026-12-03) accept a database with `private_users` or one already renamed to `office_users`, so
they run in either order.

### Financiero companion branches

Financiero (the `financiero` submodule, `github.com/ideal10/financiero`) carries companion branches with the same names, based on financiero's `main` (its modernized line, which contains `master`):

| AMS branch | Financiero branch | Delivers on the financiero side |
|---|---|---|
| `feature/entity-portals` | `feature/entity-portals`, no commits of its own: `main` already calls `/office` | |
| `feature/treasury-transaction-interim-log` | `feature/treasury-transaction-interim-log`, on `main` | Booking cycles and reversal of electronic payments (`modules/Tesoreria/PagoElectronico/`), their closed-period check, database tests in CI |
| `feature/ideal10-site-merge` | `feature/ideal10-site-merge`, on the ledger companion | `AMS\Content`: the help and the general publications of the home page are read through the bridge instead of ideal-10.com's own API; `App\Ideal10` and `IDEAL10_API_*` are gone |
| `feature/ideal10-oauth-sso` | `feature/ideal10-oauth-sso`, on the site-merge companion | `App\Identity`: the `usuarios` inventory and guard, `UserDirectory`, `LoginSession`, `IDENTITY_MODE`; sign-in through the central AMS issuer (`App\Identity\Oidc`, `IDENTITY_MODE=idp`) |
| `feature/parties` | `feature/parties`, on the oauth-sso companion | `api/terceros-save.php`, `api/terceros-records.php`, `api/terceros-fingerprints.php` |
| `feature/ica-tax` | `feature/ica-tax`, on the parties companion | `api/ica-tax-posting.php` and the ICA posting rules |
| `feature/document-management` | none; its endpoints are on `main` | `api/organization.php` |

**Submodule pointer:** AMS `main` and entity-portals pin Financiero `main`. The last commit of the ledger branch pins the
top companion, `feature/ica-tax`, which contains the others, and the branches above inherit that pin.

Rules:

- **Deploy Financiero before AMS**, with two exceptions. The first: any Financiero from its `main` line calls
  `/office/api/financiero`, so it needs an AMS that already has entity-portals. Until then production Financiero stays on
  the line that calls `/private/api`, which entity-portals keeps answering.
- **Second exception, the help and the general publications:** AMS goes first there. The companion `feature/ideal10-site-merge` reads them from bridge routes that only AMS's `feature/ideal10-site-merge` serves; the other way around, Financiero shows neither until AMS is deployed.
- **Rebase them together.** When an AMS branch with a companion is rewritten, rebase the financiero branch the same way, bottom-up, and push both with `--force-with-lease`, Financiero first. If a pinned companion is rewritten, move the AMS pointer to the new commit (an old pointer would stop resolving on the remote).
- **When financiero's `main` moves,** rebase its companions onto it bottom-up, and regenerate the `usuarios` allowlist and inventory on `feature/ideal10-oauth-sso` (`php tools/identity/user-table-inventory.php --allowlist`, then `--docs`) because new `main` code may query `usuarios`.
- **Plans stay in AMS.** Financiero's `docs/identity.md` links to `docs/plans/ideal10-oauth-sso.md` and this roadmap; it records only financiero-side status.
- Financiero is checked out as the submodule of the matching AMS worktree (`.claude/worktrees/<name>/financiero`). The main checkout's `financiero` folder is the user's own; leave it alone.

Each branch is its own PR and production release. The next one starts its rollout only after the previous one is deployed and smoke-tested.

### Stack ownership

- One session, with its subagents, owns all ten branches and their Financiero companions, and may commit to any of them.
- **A change goes in the branch that owns the feature,** not as a patch in a later one: morph aliases, portals and account routes in entity-portals, ledger in the ledger branch, entity settings in tenant-settings, PDF kit in pdf-document-restyle, Counter styling in site-merge. A general fix to code that is already on `main` goes in the first branch. The branches above are then restacked.
- **One computer at a time.** See "Setting up another computer".

### Stacking rules

- Each branch is based on the tip of the one before it, and the first one is based on `main`.
- **Back up first.** Before rewriting a branch, create and push `backup/<branch>-<date>`.
- **When a branch is rewritten,** restack every branch above it in one `git rebase --update-refs` on local `restack/*`
  copies, then push bottom-up with `--force-with-lease` (steps in the stack handoff, "Restack set").
- **When a branch merges into `main`,** rebase the next one with `git rebase --onto main <merged tip>`. Then re-check its plan against the merged code before implementing.
- **Code branches** re-run their affected tests after every restack; site-merge also re-runs the visual suite. The full test suite runs only at milestones, on the top of the stack.
- **When `main` moves,** rebase the first branch onto it and restack the rest once, bottom-up. Treasury work on `main`
  still uses `Private`/`Public` paths, so expect rename conflicts in entity-portals.
- **This file lives on `feature/treasury-transaction-interim-log`.** Edit it only there and restack, so every branch
  above carries the same copy. Entity-portals, below it, does not have the file. Branch-specific detail belongs in that
  branch's own plan, and tips in the stack handoff.

### What is approved and what is not

| Approved with the ICA plan (2026-12-17) | Needs a separate yes each time |
|---|---|
| Work and commits on the ten stack branches and their Financiero companions | Merging to `main`, or opening a pull request |
| `--force-with-lease` pushes to them, after a backup and passing affected tests | Deploying |
| | Running the ICA import on real municipal data |
| | Deleting branches or backups |

If a remote has commits we don't have, stop and ask. Never use a plain `--force`.

### Working agreements

- Subagents do the work, one writer per worktree at a time; the main session supervises. Worktrees live under `.claude/worktrees/<name>`.
- One dynamic workflow per step, under five agents unless the user asks for more: scout, build, test, review by an agent that didn't write the code, then fix and commit. The main session reads each result before writing the next. A failed "done when" stops the sequence, and design questions go back to the user.
- Models: Opus for rebase conflicts with logic, ledger, engine, party writes, filing, accounting, import mapping, security and all final reviews; Sonnet for CRUD, screens, Tailwind, PDFs, endpoints, tests and docs; Haiku for inventories, mechanical renames, translation keys and running tests.
- **Tests:** one test process at a time, with a database of its own; affected suites only, except at milestones.
- Small conventional commits. **No AI attribution** of any kind in commits, pull requests or comments.
- Commit finished work; commit unfinished work as `wip:` with a note in the handoff, and squash it later. Push Financiero before AMS so submodule pointers resolve.
- After every workflow, and before stopping, update the branch's handoff and the stack handoff, then push. Never leave needed state only in a worktree, a script or memory.
- Each handoff records: done, next, commit IDs, test commands with their last results, open questions, deviations from the plan, and the Financiero companion branch and commit.

### Setting up another computer

Git is the only thing that travels.

1. Make sure the session on the other computer has pushed and stopped.
2. `git clone --recurse-submodules` the AMS repository, then `git fetch --all` in it and in `financiero`.
3. Compare the remote tips with the stack handoff. If they differ, stop and ask; reset nothing.
4. Create the worktrees you need: `git worktree add .claude/worktrees/<name> <branch>`, then `git submodule update --init` inside each.
5. Give each worktree its own `.env` (from `.env.example`), `vendor` (`composer install`) and `node_modules` (`npm ci`). To run the app from several worktrees at once, give each its own `COMPOSE_PROJECT_NAME` and ports.
6. Start Sail in the main checkout. Create a test database per worktree and pass it as `DB_DATABASE` (the command is in `treasury-transaction-interim-log.md`, "Test environment"). PHPUnit's default is `testing`.
7. Run the tests listed in the branch's handoff before changing anything.

Values to fill in, never committed, and where they come from:

| Value | Where to get it |
|---|---|
| `APP_KEY` | generate a new one (`artisan key:generate`) |
| `DB_*`, `REDIS_*`, `MAIL_*`, `PUSHER_*` | the Sail defaults in `.env.example` |
| `FINANCIERO_*` | `docs/local-development.md`; `just fin-setup` sets them |
| `AMS_TOKEN`, `AMS_INBOUND_TOKEN` (in `financiero/.env`) and the tenant's `financiero_api_token` | minted locally by `just bridge` |
| eCollect and Wompi test credentials, AWS keys | the user; only needed to try those integrations |
| Database copies for rehearsals or manual checks | the user; never commit or upload them |

## The entity model

Today there are three overlapping ideas:

- **AMS tenants:** central `tenants`, with one database each. Identity columns (`entity`, `department`, `slogan`, `website`, …) live on the central row, and a central `Welcome` directory lists them.
- **ideal-10.com entities:**
  - `entities` (slug, name, logo, `client_id`) and their sub-entities (`entity_links`: name, `href`, logo, order), shown in the Admin entity directory;
  - `clients`, which feed the Site's logo ticker.
- **Office/Counter portals:** these exist per tenant.

The target is a single central `entities` table. Each concern has one owner:

| Concern | Where it lives | Branch |
|---|---|---|
| Identity: name, slug, code, `parent_id` / `entity_level_id` hierarchy, `is_active`, branding (logo; colours deferred) | central `entities`, `entity_levels` | entity-portals |
| AMS footprint: `tenant_id` (nullable, unique), `is_office_enabled` / `is_counter_enabled`, modules as entity-scoped Pennant flags, hosts from tenancy `domains` | central `entities` + tenancy | entity-portals |
| The entity's own data: legal name, NIT, address, contact, bank account, payroll operator, document templates | tenant `entity_settings`, edited by entity staff in Office | tenant-settings |
| Payment gateway settings (eCollect, Wompi) | tenant `electronic_payment_settings`; Admin edits them inside `$tenant->run()` | tenant-settings |
| Directory presentation: Site logo-ticker link (`client_id`), `is_listed` for the public Site directory, the read-only Admin directory | `entities.client_id`, `entities.is_listed`, Site and Admin pages | site-merge |
| Shared `subdomain`: one label per entity, used for both its Financiero host (`{subdomain}.` + `FINANCIERO_APP_HOST`) and its AMS host (`{subdomain}.webams.co`, which must match the tenant's domain) | `entities.subdomain` | site-merge |
| Products an entity uses: Financiero and AMS links are built from `subdomain` and env, never stored; other systems (website, other) are `entity_links` rows | `entity_links` (entity FK, kind, name, `href`, order) | site-merge |
| OAuth clients for those products, and staff sign-in across them | central IdP tables (one central issuer); claims from central data, since the issuer cannot read tenant `entity_settings` | oauth-sso |

Rules that every branch follows:

- **Only `feature/entity-portals` creates `entities`.** Later branches add columns or tables through new incremental migrations. Site-merge's content migration is not on `main` yet, so it is edited to stop creating its own `entities` table.
- **Display name and legal name differ.** `entities.name` is the display name, used in directories, Admin lists and search. The tenant's `entity_settings.entity` is the legal or letterhead name printed on documents.
- **An entity without a tenant is valid.** Examples are a directory-only organization or a Financiero-only office. Office and Counter can only be enabled when a tenant is attached.
- **ideal-10 sub-entities become child entities** (`parent_id`) when they are organizations (for example a township's alcaldía and its servicios públicos); a `*.ideal-10.com` href gives the child its `subdomain`. Links to systems that are not organizations stay plain product links of the parent. The importer matches by subdomain, then slug, and reports anything it cannot place.
- **There is no "Tenants" concept in the Admin UI.** Operators manage entities. Attaching a tenant, its domains and its portals is part of the entity form.
- **The directory reads central data only.** It never enters a tenant:
  - after entity-portals, the existing central `Welcome` directory reads `entities`;
  - site-merge then replaces it with the Site directory and the Admin directory.

## Identity

| Who | Account | Introduced or changed by |
|---|---|---|
| Platform operators | central `admin_users` (ideal-10 users merged in) | site-merge (merge + domain-routed Admin) |
| Entity staff | tenant `office_users` | entity-portals (rename) |
| Citizens | tenant `counter_users` | entity-portals (rename) |
| Machine-to-machine (Financiero → AMS) | central `financiero_service_principals` (Sanctum) | unchanged |

oauth-sso builds on the stable result:

- stable morph aliases and guards (entity-portals);
- entities with an optional tenant (entity-portals);
- tenant-owned entity data (tenant-settings);
- one Admin on `APP_ADMIN_DOMAINS` and product links per entity (site-merge).

Issuer model (decided 2026-12-10): **one central issuer** with entity-scoped accounts and an `entity` claim, so staff of entities without a tenant can sign in too. It needs a central identity store, and its claims come from central data (`entities`), not tenant `entity_settings`. A per-tenant issuer was rejected because it cannot serve tenant-less entities.

## Decisions log

Entries keep the branch numbers and commit hashes of their date. Current numbers are in "Landing order".

- 2026-11-27: AMS is proposed as the SSO identity provider (`ideal10-oauth-sso.md`).
- 2026-12-01: tenant-settings moves non-tenancy settings into the tenant databases.
- 2026-12-03: entity-portals lands before tenant-settings, with no `entity_portals` table.
- 2026-12-05: site-merge is moved after tenant-settings (previously it was meant to land first). As a result:
  - ideal-10 entities and the entity directory merge with AMS tenants and the Office/Counter portals into one central `entities`;
  - site-merge drops from its plan the tenant settings and payment settings that tenant-settings moves;
  - oauth-sso lands last, on the unified backend.
- 2026-12-06: `migrate:dfu` is retired (every v0.1 tenant has been migrated). The `dfu:` namespace now collects the tools that move Financiero data into AMS; entity-portals renames `migrate:dfu-property-tax-agreements` to `dfu:property-tax-agreements` (old name kept as an alias).
- 2026-12-06: entity-portals reads the entity through `Tenant::entityRecord()` (the `tenants.entity` column shadows `entity()`) and `Entity` uses the central connection. tenant-settings, which moves that column, may rename the relation to `entity()`.

- 2026-12-07: tenant-settings implemented (steps 2-8). The shared `tenant` Inertia prop leaked `tenants.data` secrets (`legacy_database_credentials`, `financiero_api_token`) to every page; it is replaced by `entity.settings`, with only public fields for Counter. Payment-settings Admin routes are tenant-scoped.
- 2026-12-10: financiero's `feature/ideal10-oauth-sso` joins the plan as the companion of the AMS branch, stacked on financiero's `feature/entity-portals`, which was rebased from `master` onto financiero's `main`. Its identity docs now describe the central issuer (`sub` = central AMS account ULID, `entity` claim). AMS submodule pointers stay as they are except entity-portals, which follows its rebased companion.
- 2026-12-10 (user decisions on the open questions):
  - entity-portals is rebased onto `main`, and the stack restacked once.
  - tenant-settings: maintenance-window rollout (readers do not fall back to central columns); the step 9 cleanup migration ships as a separate later release; the PDF logo and signature uploads move from the Admin tenant form to the Office entity-settings page; the payroll operator is editable in Office (the Financiero API still writes it too); `tenants:copy-settings` copies every tenant, inactive ones included.
  - site-merge: one shared `entities.subdomain` builds both the Financiero and AMS links from env (`FINANCIERO_APP_HOST` is the Financiero base domain); sub-entities become child entities only when they are organizations; the importer matches by subdomain, then slug; `clients` stay separate; the Site directory (`/entidades`) lists active entities with `is_listed`.
  - Admin redesign: no "Desvincular AMS" action; logo only (colour pickers deferred); directory buttons "Pagos y consultas" (Counter) and "Acceso funcionarios" (Office).
  - oauth-sso: one central issuer.

- 2026-12-17 (user decisions):
  - The ICA plan (`ica-tax.md`) is approved. The stack becomes the eight branches above: the ledger goes first, `pdf-document-restyle` joins after tenant-settings, and `parties` and `ica-tax` are added at the top. The approval covers the actions listed under "What is approved and what is not".
  - A ledger failure never blocks a payment, for property tax or ICA: the payment is saved, and the ledger is written after it and repaired when that fails.
  - Payments that are withdrawn and confirmed again are managed automatically: AMS reverses and rebooks them in Financiero, in order. Staff only act on failures.
  - All five known ledger fixes were made now, in branch 1, instead of being left for later (`treasury-transaction-interim-log.md`, "Decisions and fixes").
  - The full test suite runs only at milestones, on the top of the stack. Every other run covers the affected suites.
  - **Correction:** the older rule of one full test run per branch does not apply.
  - This file moves from entity-portals to branch 1, `feature/treasury-transaction-interim-log`.
- 2026-12-17 (Financiero `main` moved): `main` is now `092c2da5c` and moved its classes to `modules/` with Spanish names (for example `app/Accounting/ClosedPeriod.php` is `modules/Contabilidad/PeriodoCerrado.php`). The ledger companion's five commits were rebased on it and adapted (tip `e1eaf6e6e`); entity-portals' companion is the same commit; oauth-sso's is `037ec5945`. The docs that named Financiero paths and classes were updated. Pushed (Financiero first). Pending: restack of the other branches.

- 2026-12-21 (parties created): AMS `feature/parties` was created on oauth-sso `53c9a925` with the tenant `parties` table, `PartyWriter`, `PartySynchronizer`, `parties:sync` and `parties:backfill-property-owners`, all behind the per-tenant `parties` feature (Financiero calls also need `financiero-main-line`). Financiero's companion `feature/parties` adds the three `terceros` endpoints on top of its oauth-sso companion. See `parties.md` and `parties-handoff.md`.
- 2026-12-21 (oauth-sso restacked and implemented): AMS `feature/ideal10-oauth-sso` was rebased onto the new site-merge tip `4a049de4` (backup `backup/ideal10-oauth-sso-pre-restack-2026-12-21` = `b3c27f93`) and now carries the central issuer, off unless `IDENTITY_ISSUER_ENABLED` (see `ideal10-oauth-sso-handoff.md`). Financiero's companion is `6ecb4490c` on `main` `df4ab5f05`: sign-in through the issuer under `IDENTITY_MODE=idp` (legacy stays the default); `App\Identity` stays in `app/`.

- 2026-12-20 (user requirement): **every branch lands dark.** Each must merge and deploy to `main` with its features off,
  behaving as `main` does and calling only what Financiero's `master` line serves, so a release is "merge, migrate"
  and nothing else. Features are switched on per tenant (per entity once entity-portals lands) afterwards, one at a
  time. The flag that says a tenant's Financiero is on its `main` line is `financiero-main-line`: it is not an API
  version, the API stays v1. Branch by branch:
  - #1 ledger: `treasury-ledger`, `financiero-posting-log`, `financiero-main-line` (done 2026-12-20, see
    `treasury-transaction-interim-log.md`, "Feature flags").
  - #2 entity-portals: the renames ship as a refactor, and `/private/*` web and `/private/api/financiero/*` keep
    answering beside `/office` (this reverses the 2026-12-03 "no `/private` aliases" decision); entities start
    with every portal and module on.
  - #3 tenant-settings: settings are copied into the tenant and the central columns kept written, read through one
    reader behind a `tenant-settings` flag (this reverses the 2026-12-10 "no dual-read" decision); the Office upload
    and payroll operator screens wait for the flag.
  - #4 `pdf-document-restyle`, #5 `counter-restyle` (and the Site inert until its domains are configured), #6 the
    issuer off by config, #7 `parties`, #8 `ica-tax`, each off by default.
  - Every branch gets a test class proving its features-off behaviour, and `main`'s versions of the tests it
    changed are run against it with everything off.
- 2026-12-26 (user decisions): what ideal-10.com gained up to `58968e1` (Financiero's help and general publications) is ported to site-merge. Its API is merged into the bridge instead of kept as a second one, and Financiero gets a new companion, `feature/ideal10-site-merge`, between entity-portals' and oauth-sso's. PHP 8.6 goes straight to AMS `main` and the stack is rebuilt on it; Financiero stays on PHP 8.5.
- 2026-12-26 (user decision): entity-portals and the ledger branch swap places; document-management joins the restack set as the tip.

## Open questions

None for the stack as a whole. "How branch 1 reaches production before branch 2" was settled on 2026-12-26 by swapping the
two: entity-portals, which serves `/office`, goes first.

Branch-specific questions live in each branch's plan.
