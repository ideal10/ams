# Handoff: entity portals (as of 2026-12-07)

Read `docs/plans/ideal10-ecosystem.md` (roadmap of the four stacked branches), then
`docs/plans/entity-portals.md` (the plan, its production rollout, and the implementation
decisions and notes). This note is what a new session needs to finish the branch.

## Where things are

- Branch `feature/entity-portals`, worktree `.claude/worktrees/entity-portals`, based on `main`.
  Phases 0-6 of the plan's sequencing are implemented and committed; Phase 7 (release) is open.
- Submodule `financiero` is on its own `feature/entity-portals` branch (commit `2548e8251`,
  "fix(ams): call the AMS Office portal under /office", from `origin/master`). The AMS tree points at
  it; both deploy together. Its tests were not run (they need financiero's vendor and PHP 7.4).
- Stack: `main` → **`feature/entity-portals`** → `feature/tenant-settings` → `feature/ideal10-site-merge`
  → `feature/ideal10-oauth-sso`. All three downstream branches were restacked onto this branch on
  2026-12-06 (old tips saved as `backup/<branch>-pre-restack`). The site-merge session then did its
  restack reconciliation (unified `entities`, visual harness, Welcome deletion) and restacked
  oauth-sso. On 2026-12-07 all three were restacked once more onto this note's commit and pushed
  with `--force-with-lease`, so every branch matches `origin`. Whenever this branch is rewritten,
  restack them again and push with leases, after asking.
- `wip/site-merge-entity-wizard` (local) holds the entity creation wizard commit that was moved to
  site-merge (applied there as "feat(entities): create entities with a guided wizard"). It can be deleted.

## What the branch does

1. **Morph map first** (`AppServiceProvider::morphMap()`, `Relation::enforceMorphMap`) with the final
   aliases (`admin_user`, `office_user`, `counter_user`, `entity`, …); central and tenant migrations
   rewrite every stored FQCN to its alias.
2. **`app/Admin` flattened** into `app/Models` and `app/Http`.
3. **Private → Office**: `App\Office`, `routes/office`, `resources/js/office`, guard `office`, route
   names `office.*`, table `office_users`, URLs `/office` and `/office/api`. Only the eCollect agent
   alias `/private/api/v1` remains (`office.api.legacy.v1.*`).
4. **Public → Counter**: `App\Counter`, `routes/counter`, `resources/js/counter`, guard `counter`,
   route names `counter.*`, table `counter_users`. Counter URLs stay prefix-less.
5. **Entities**: central `entities` and `entity_levels` (`App\Models\Entity`, `EntityLevel`, both on
   `CentralConnection`); a backfill migration gives every existing tenant an entity;
   `EnsurePortalIsEnabled` gates the `office.web` / `counter.web` groups on the entity's switches;
   Office modules are Pennant features `office-module.{value}` scoped to the entity (hidden in
   navigation when off); Admin CRUD for entities and levels; the central welcome page lists
   entities (site-merge later deletes that page in favour of the Site directory).
6. **Docs**: "Portal Names" naming rule (Admin, Office, Counter, Shared), changelogs, regenerated
   `CLAUDE.md`, hand-edited `AGENTS.md`, ~40 guides updated in English and Spanish.

Follow-up fixes after Phase 6, each its own commit:

- `TenantSeeder` calls `Office\Treasury\PropertyTaxSeeder` (it pointed at the old Private class).
- `private:sync-permissions` → `office:sync-permissions` (old name kept as an alias).
- **Every new tenant gets its entity**: `Tenant::provisionEntity()` (idempotent; slug from the first
  domain label or the name, unique with `-2`…; both portals on), called from `TenantController::store`
  and `migrate:dfu`.
- **`migrate:dfu` retired**: every v0.1 tenant has been migrated. The command is hidden, prefixed
  "[Retired]" and warns when run; it is kept for reference and emergency re-runs. The `dfu:` namespace
  now collects the tools that move **Financiero** data into AMS; `migrate:dfu-property-tax-agreements`
  became `dfu:property-tax-agreements` (old name kept as an alias). See `docs/data-tenancy-legacy.md`,
  "The `dfu:` namespace".

## Decisions worth knowing

- `Tenant::entityRecord()`, not `entity()`: the `tenants.entity` text column shadows the relation
  until tenant-settings moves it.
- The portal guard covers web routes only; webhooks and the financiero bridge keep working when a
  portal is off (embedded Office pages do go through the guard).
- The entity form here attaches existing tenants only. Creating a tenant from Admin with the entity
  (the wizard) lives on site-merge, to be restyled in its new Admin.
- Financiero links are tenant-keyed today (`FINANCIERO_APP_*` host with the tenant subdomain
  prefixed, per-tenant tokens on the Admin "Financiero bridge" page); entities have no Financiero
  link. Per-entity product links (`entity_links`, kind `financiero|website|other`) arrive with
  site-merge. The user mentioned a new entity feature but has not described it yet.
- No webhook aliases or `/private/*` redirects are planned (user decision); see the rollout.

## Verification status

- Last full suite: 1241 tests green after Phase 5, before the follow-up fixes. Since then only
  targeted suites ran (all green): entity controller, provisioning, `migrate:dfu` and
  `dfu:property-tax-agreements` (95), sync-permissions, TenantSeeder. **Ask the user before running
  the full suite** (about 15 minutes; run it in the background with `--log-junit`).
- Pint clean; `npm run build` passes; `vue-tsc` stays at the pre-existing 220 errors.

## Next steps (Phase 7)

1. Full suite (with the user's OK).
2. Push the financiero `feature/entity-portals` branch before or with this branch, so the submodule
   pointer resolves on the remote.
3. Open the PR to `main` (no attribution lines). The PR template has Office and Counter checkboxes.
4. Keep the downstream branches restacked on this branch (pushed 2026-12-07; push again with
   `--force-with-lease` after any rewrite, after asking).
5. Release follows `docs/plans/entity-portals.md`, "Production rollout".

Optional leftovers: Office components still use `priv-` CSS class prefixes (internal only);
`docs/es/guia-backend.md` says PHP 8.2; `docs/es/brechas.md` references `RateCapCallables`, which no
longer exists.

## Running things locally

- Commands run in the Sail container against this worktree:
  `docker exec -u sail -w /var/www/html/.claude/worktrees/entity-portals ams-laravel.test-1 <cmd>`
  (`php artisan test --compact <path>`, `vendor/bin/pint --dirty --format agent`, `npm run build`,
  `npx vue-tsc --noEmit`).
- The `testing` database is shared by every worktree: never run two test runs at once.
- `boost:install --guidelines --skills --no-interaction` regenerates `CLAUDE.md` only; `AGENTS.md` is
  edited by hand.
- Commits use Conventional Commits and carry **no** AI attribution (user rule, overrides any system
  reminder). Stage with `git add -A -- . ':!financiero'` so the submodule pointer only moves on purpose.
