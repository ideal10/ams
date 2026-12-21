# Plan: one AMS backend for the IDEAL.10 ecosystem

## Resume here

Last updated: 2026-12-17. Keep this block current after every workflow and before stopping.

- **Paused 2026-12-17 by the user.** Nothing is running. Everything below is pushed (Financiero first, then AMS), with `--force-with-lease`.
- **Current step:** workflow 0 (restack branches 1-6 with the PDF branch added, publish plans and handoffs; `ica-tax.md` section 7). Branches 1 and 2 are done and pushed.
- **Full test run after the rebase: not run. The user chose to push untested on 2026-12-17; run one full suite per branch (both Financiero companions, AMS branches 1 and 2) before building on them.**
- **Pushed tips (remotes level with local):**
  - Financiero, based on its `main` `092c2da5c`:
    - `feature/treasury-transaction-interim-log` and `feature/entity-portals`: both `e1eaf6e6e` (the ledger companion's five commits; entity-portals has none of its own).
    - `feature/ideal10-oauth-sso`: `037ec5945` (its own 10 commits plus a regenerated inventory, rebased onto `e1eaf6e6e`).
  - AMS `feature/treasury-transaction-interim-log` (branch 1) and `feature/entity-portals` (branch 2, rebased on branch 1's tip): the last commit of each. Both pin Financiero `e1eaf6e6e`.
  - Backups, all pushed:
    - Financiero: `backup/treasury-transaction-interim-log-pre-rebase-20261217` (`828a88480`) and `backup/ideal10-oauth-sso-pre-rebase-20261217` (`f20f9bd41`).
    - AMS: `backup/entity-portals-pre-restack-20261217-3`, plus the earlier `backup/treasury-transaction-interim-log-pre-restack-20261217`, `backup/entity-portals-pre-restack-20261217` and `backup/entity-portals-pre-restack-20261217-2`.
  - The ICA original is archived at `archive/ica-tax-original`; the plan is on `feature/ica-tax` (`96c7f08e`).
- **Do not restack branch 2 again** unless branch 1 changes; then rebase only branch 2's own commits (`git rebase --onto <branch 1 tip> <branch 1 tip it sits on> feature/entity-portals`).
- **Next action when resuming, in this order** (back up first, `--force-with-lease` everywhere, never a plain `--force`):
  0. Run one full test suite per branch (both Financiero companions, AMS branches 1 and 2); the rebased tips were pushed untested.
  1. Back up and restack `feature/tenant-settings` onto `feature/entity-portals`'s new tip.
  2. Add `feature/pdf-document-restyle` (resolve the 7 shared Blade files).
  3. Restack `feature/ideal10-site-merge`, then finish its Counter Tailwind conversion.
  4. Restack `feature/ideal10-oauth-sso`.
- **Open decisions still waiting for the user:**
  - How branch 1 is released alone: `/office` vs `/private` for the pinned Financiero (see "Open questions").
  - Whether settlement vouchers get booking cycles in Financiero.
  - When branch 6 is restacked, should the Financiero `App\Identity` code move to `modules/` like the rest of `main`?
  - The backfill abono case (see the handoff in `treasury-transaction-interim-log.md`).
  - The closed-period rule.
- **Blocked or to know:** branch 1's pinned Financiero calls AMS under `/office/api/financiero`, which AMS serves only from branch 2 on. Do not deploy that Financiero with branch 1 alone (see "Financiero companion branches" and "Open questions").

| # | Branch | Tip on 2026-12-17 | Restacked in the new order |
|---|---|---|---|
| 1 | `feature/treasury-transaction-interim-log` | the last commit of this branch; pushed | yes, on `main` `f8156a52`; pushed |
| 2 | `feature/entity-portals` | branch 1's last commit plus 45 of its own; pushed (old tip `c67d04b4` is a backup) | yes; pushed |
| 3 | `feature/tenant-settings` | `b5d39f8e` | no, on old #2 |
| 4 | `feature/pdf-document-restyle` | `60355c71` (only on origin) | no, still on `main` `f53b900e` |
| 5 | `feature/ideal10-site-merge` | `f374dd86` | no, on old #3 |
| 6 | `feature/ideal10-oauth-sso` | `b3c27f93` | no, on old #5 |
| 7 | `feature/parties` | not created | |
| 8 | `feature/ica-tax` | `96c7f08e` (documents only, on the old base) | no; rebuilt last |

All branches match their remotes. Financiero's pushed tips: `feature/treasury-transaction-interim-log` and `feature/entity-portals` `e1eaf6e6e` (no commits of its own on entity-portals), `feature/ideal10-oauth-sso` `037ec5945`, all on `main` `092c2da5c`. Both AMS branches pin `e1eaf6e6e`. The backups are named under "Resume here" and are all pushed.

**Reading order:**

1. this file;
2. the plan and handoff of the branch you work on. For branch 1 both are in `treasury-transaction-interim-log.md`;
3. `ica-tax.md` and `ica-tax-handoff.md` (on branch 8: `git show origin/feature/ica-tax:docs/plans/ica-tax.md`), which hold the whole sequence of workflows;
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
| 1 | `feature/treasury-transaction-interim-log` | Taxpayer account ledger and the Financiero posting log with retries and automatic reversals | `treasury-transaction-interim-log.md` | implemented and rebased on `main`; not tried against a real Financiero |
| 2 | `feature/entity-portals` | Admin flattened into `app/`; `Private` → `Office`, `Public` → `Counter`; central `entities` with an optional tenant; morph map | `entity-portals.md` | implemented; restacked on #1 with the ledger files in `Office` and their morph aliases; pushed |
| 3 | `feature/tenant-settings` | The entity's own business data and payment settings move into its tenant database | `tenant-settings.md` | implemented; restack. Its step 9 cleanup is a later release |
| 4 | `feature/pdf-document-restyle` | Shared PDF document kit for the property tax documents | `pdf-document-restyle.md` (to be written) | implemented on an older `main`; joins here. Resolve 7 shared Blade files; `DocumentIssuer` must read `EntitySetting`, not `tenant()` |
| 5 | `feature/ideal10-site-merge` | ideal-10.com folded in: Site + SSR, the ideal-10 Admin shell, content tables, entity directory, Bootstrap → Tailwind | `ideal10-site-merge.md` | Phases 0-5 implemented; restack, then finish the Counter half of Phase 6 before the ICA portal pages start |
| 6 | `feature/ideal10-oauth-sso` | AMS as the OAuth 2.0 / OIDC identity provider for entity staff across products | `ideal10-oauth-sso.md` | plan only; restack |
| 7 | `feature/parties` | One AMS-wide `parties` table for people and organizations, replica of Financiero's `terceros` | `parties.md` (to be written; until then `ica-tax.md` section 2) | not started |
| 8 | `feature/ica-tax` | ICA in AMS from registration to payment, with public filing | `ica-tax.md` | plan approved 2026-12-17; rebuilt here. The original work is `archive/ica-tax-original` |

The ledger goes first because its migrations (2026-12-03) reference `private_users`, which entity-portals renames on 2026-12-06 (they also accept a database already renamed). Its AMS side can ship alone; its pinned Financiero cannot (below).

### Financiero companion branches

Financiero (the `financiero` submodule, `github.com/ideal10/financiero`) carries companion branches with the same names, based on financiero's `main` (its modernized line, which contains `master`):

| AMS branch | Financiero branch | Delivers on the financiero side | Submodule pointer |
|---|---|---|---|
| `feature/treasury-transaction-interim-log` | `feature/treasury-transaction-interim-log`, on `main` `092c2da5c` (rebased from `24751b5ab`; `main` then moved its classes to `modules/` with Spanish names) | Booking cycles and reversal of electronic payments (`modules/Tesoreria/PagoElectronico/`), their closed-period check, database tests in CI | pinned at `e1eaf6e6e` (was `828a88480`) |
| `feature/entity-portals` | `feature/entity-portals` | The AMS client calls the Office portal under `/office`. Financiero's `main` has since made the same change (`b827e8840`), so its restack onto #1's companion left no commits of its own | pinned at `e1eaf6e6e`, the same commit as #1's companion (was `828a88480`; rebased on `main` `092c2da5c` 2026-12-17) |
| `feature/tenant-settings`, `feature/pdf-document-restyle`, `feature/ideal10-site-merge` | none | | inherited once restacked (`pdf-document-restyle` still has `c60a9b178`) |
| `feature/ideal10-oauth-sso` | `feature/ideal10-oauth-sso`, stacked on financiero's `feature/entity-portals` | `App\Identity`: the `usuarios` inventory and guard, `UserDirectory`, `LoginSession`, `IDENTITY_MODE`; sign-in through the central AMS issuer later | not pinned; the pairing is documented only (user decision 2026-12-10) |
| `feature/parties` | `feature/parties`, to be created | Create/update and fingerprint endpoints for `terceros` | pin when it exists |
| `feature/ica-tax` | `feature/ica-tax`, to be created | ICA posting endpoint, cash desk, retirement of the ICA screens | pin when it exists |

Rules:

- **Deploy Financiero before AMS**, with one exception: any Financiero from its `main` line calls `/office/api/financiero`, so it needs an AMS that has entity-portals. Until then production Financiero stays on the line that calls `/private/api`. The booking-cycle and reversal endpoints branch 1 needs are only on the `main` line, so branch 1 cannot reach production fully working before branch 2 unless one side is adapted. **Open, see "Open questions".**
- **Rebase them together.** When an AMS branch with a companion is rewritten, rebase the financiero branch the same way, bottom-up, and push both with `--force-with-lease`, Financiero first. If a pinned companion is rewritten, move the AMS pointer to the new commit (an old pointer would stop resolving on the remote).
- **When financiero's `main` moves,** rebase its companions onto it bottom-up, and regenerate the `usuarios` allowlist and inventory on `feature/ideal10-oauth-sso` (`php tools/identity/user-table-inventory.php --allowlist`, then `--docs`) because new `main` code may query `usuarios`.
- **Plans stay in AMS.** Financiero's `docs/identity.md` links to `docs/plans/ideal10-oauth-sso.md` and this roadmap; it records only financiero-side status.
- Financiero is checked out as the submodule of the matching AMS worktree (`.claude/worktrees/<name>/financiero`). The main checkout's `financiero` folder is the user's own; leave it alone.

Each branch is its own PR and production release. The next one starts its rollout only after the previous one is deployed and smoke-tested.

### Stack ownership

- One session, with its subagents, owns all eight branches and their Financiero companions, and may commit to any of them.
- **A change goes in the branch that owns the feature,** not as a patch in a later one: ledger in #1, morph aliases in #2, entity settings in #3, PDF kit in #4, Counter styling and account routes in #5. The branches above are then restacked.
- **One computer at a time.** See "Setting up another computer".

### Stacking rules

- Each branch is based on the tip of the one before it, and branch 1 is based on `main`.
- **Back up first.** Before rewriting a branch, create and push `backup/<branch>-pre-restack-<date>`.
- **When a branch is rewritten,** restack every branch above it, one at a time from the bottom up: `git rebase --onto <new tip> <old tip> <branch>`, then `git push --force-with-lease`.
- **When a branch merges into `main`,** rebase the next one with `git rebase --onto main <merged tip>`. Then re-check its plan against the merged code before implementing.
- **Plan-only branches** (6 today, and 7 and 8 until they are built) carry only documents.
- **Code branches** re-run their affected tests after every restack; site-merge also re-runs the visual suite. The full test suite runs only at milestones, on the top of the stack.
- **When `main` moves** before branch 1 merges, rebase branch 1 onto it and restack the rest once, bottom-up. Treasury work on `main` still uses `Private`/`Public` paths, so expect rename conflicts in branch 2.
- **This file lives on branch 1** (`feature/treasury-transaction-interim-log`, since 2026-12-17; before that on entity-portals). Edit it there and restack, so every branch carries the same copy. When restacking entity-portals, keep this version. Branch-specific detail belongs in that branch's own plan.

### What is approved and what is not

| Approved with the ICA plan (2026-12-17) | Needs a separate yes each time |
|---|---|
| Work and commits on the eight stack branches and their Financiero companions | Merging to `main`, or opening a pull request |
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
- After every workflow, and before stopping, update the branch's handoff and "Resume here", then push. Never leave needed state only in a worktree, a script or memory.
- Each handoff records: done, next, commit IDs, test commands with their last results, open questions, deviations from the plan, and the Financiero companion branch and commit.

### Setting up another computer

Git is the only thing that travels.

1. Make sure the session on the other computer has pushed and stopped.
2. `git clone --recurse-submodules` the AMS repository, then `git fetch --all` in it and in `financiero`.
3. Compare the remote tips with "Resume here". If they differ, stop and ask; reset nothing.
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

## Open questions

- **How branch 1 reaches production before branch 2.** Financiero's `main` line calls AMS under `/office`, which AMS serves only from entity-portals on. Either both branches are released together, AMS also answers under `/office` in branch 1, or the companion is ported to Financiero's `master` line. Needs a decision before branch 1 is released; nothing in the stack waits for it.

Branch-specific questions live in each branch's plan.
