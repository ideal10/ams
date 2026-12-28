# Handoff: restacked stack + Office rewrite on the Ideal 10 stylebook (2026-12-28)

Read first: `docs/plans/ideal10-ecosystem.md` and `docs/plans/stack-handoff.md` in the AMS repo.
Rules that always apply: no AI attribution trailers or lines anywhere; no plain `--force`
(only `--force-with-lease=<ref>:<sha>` after a backup); stage with explicit paths so the
`financiero` submodule pointer never moves; one test run at a time; fin_test1 holds real municipal
data (report counts and ids only).

## State on origin (all pushed 2026-12-28)

Stack, bottom to top, each rebased onto the one below, the first onto `origin/main` (5a9ec429):

| Branch | Tip |
|---|---|
| `feature/entity-portals` | 83108216 |
| `feature/treasury-transaction-interim-log` | 445a9793 |
| `feature/tenant-settings` | b10ddd1d |
| `feature/admin-command-runner` | e10be3d1 |
| `feature/pdf-document-restyle` | bc0c986d |
| `feature/ideal10-site-merge` | 3e9220e7 |
| `feature/ideal10-oauth-sso` | 14de6cbf |
| `feature/parties` | 6e8b2d07 |
| `feature/ica-tax` | 9b4cc6c6 |
| `feature/document-management` | c450d83b |
| `feature/office-stylebook` (new, on top) | 146a7a21 at push time |

Notes:
- The old order in older notes ("treasury first") was wrong: `entity-portals` is the lowest branch.
- The unpushed Counter ICA form commits (nine) and the three fixes (`e4ce599f`, `00bc3078`,
  `6e10c44e`) are included in `ica-tax`.
- Local safety nets: `backup/<branch>-pre-restack-2026-12-28` and
  `backup/<branch>-origin-pre-restack-2026-12-28`. Deleting them needs a separate yes.
- All five top branches pin `financiero` at 152bffce (tip of Financiero `feature/ica-tax`).
  `entity-portals` pins `b8d88dd5`, which exists only on Financiero `backup/*-2026-12-26` branches.

## feature/office-stylebook

Every Office screen (`resources/js/office`) now uses Tailwind 4 and `@ideal10/stylebook`
(no Bootstrap classes, `data-bs-*`, or scss in Office). Dev-verified by an agent: `tests/Office`
1773 passed; `vue-tsc` 0 errors under `resources/js/office` (86 elsewhere, Counter and others);
~40 screens at 1440 and 390 px with no console errors.

The follow-up (bump to `github:ideal10/stylebook#v0.3.2`, drop the Ctrl+K blur workaround in
`NavigationSearchBox`, show the "Seleccione una actividad" placeholder in `IcaActivityPicker.vue`)
is done, in three commits on top of 146a7a21: `d799b399` (stylebook v0.3.2), `826312a7`
(blur workaround removed), `d4c78e33` (picker placeholder). These are pushed with this handoff.

Caveats from the follow-up:
- `package-lock.json` was hand-edited (resolved commit `18efc7f971a40571a69d5f219955c1d8963eac73`)
  because npm refused git fetches with `EALLOWGIT`. Run `npm install` where git fetches are
  allowed and commit any lock difference.
- The dev Vite server must be restarted to drop its stale pre-bundled stylebook.
- Stylebook bug (report to the session "Stylebook pilot worktree", do not work around): an
  empty-state row in a `ui-table--striped` table gets the grey stripe (invoices, agreements,
  authorized invoices lists).
- Tests: after the bump, `tests/Office` showed 24 failures (the earlier run on the pre-bump
  branch had 0 of 1773). 15 are `file_put_contents(): Failed to open stream: No such file or
  directory` in `SpreadsheetCellCache` (mass account statement, mass persuasive invoice,
  persuasive invoice generation exports); 9 were not examined. No baseline rerun was made and
  the cause is undiagnosed (not shown to be environmental or caused by the commits, which only
  touch package.json/lock, `NavigationSearchBox`, `IcaActivityPicker`, `IcaSheet.vue`). Note
  `storage/framework/cache/spreadsheet` (the `spreadsheet` cache store) is root-owned in the
  worktree, a lead worth checking.

## Open work

1. **Diagnose the 24 `tests/Office` failures** described above.
2. **`dm-badge--*` leftovers.** Status-to-badge maps still hold strings like `'dm-badge--success'`
   (`''` = neutral) that are turned back into stylebook tones by stripping the prefix.
   Files: `formatting/archiveFiles.ts`, `types/qualityDocuments.ts`, `types/internalAudit.ts`
   (about eight maps), `formatting/archiveTones.ts` and `formatting/internalAudit.ts` (two
   `badgeTone` helpers), and `.replace('dm-badge--', '')` in `pages/mipg/quality-documents/{Index,Changes,Show}.vue`.
   Fix: make the maps hold `UiTone` values (`'success'|'warning'|'danger'|'neutral'`), delete both
   helpers and the three `.replace` calls. About 6 files, mechanical.
3. **`DmMessages` / `useMessages`.** A home-made global modal (`composables/useMessages.ts`,
   `components/document-management/DmMessages.vue`, mounted in `layouts/DocumentManagement.vue`)
   used by about 30 files (document-management, internal-audit, quality-documents pages,
   `useUnsavedChanges.ts`, `useArchiveRequest.ts`). It keeps a `dm-message` marker class for Escape
   handling. Fix: keep the `useMessages` API and re-implement it over the stylebook's `UiModal` /
   confirm so call sites do not change, then delete `DmMessages.vue`.
4. **Not rendered yet:** person dialog autofocus, Escape on stacked dialogs, the annulled-row
   tint on agreement lists. The dev DB lacks a retention schedule, locations, agreements and
   Financiero data for the document-management screens; seed them and check in a browser.
   Also no form was submitted against the dev DB after the `.url` route change on `form.post/put/patch`.
5. **Remaining type errors outside Office (86):** Counter and others, e.g. a `RouteDefinition`
   passed to `form.post` (use `.url`), and Wayfinder model-binding mismatches.
6. **Financiero companion branches** were not restacked or pushed. Check whether each companion
   (`feature/ica-tax` 152bffce, `feature/ideal10-oauth-sso` 3635bc36a, `feature/parties` 7f1b8ffc,
   others) still matches the AMS pins; push only fast-forwards without asking, anything else needs a yes.
7. **Tests on the rebased lower branches** were not run after the restack (only conflict-touched
   files). Per roadmap, run the full suite once at the top of the stack (ask first, one run at a time).
8. **Dev environment:** `.env` of the document-management worktree has `SAIL_XDEBUG_MODE=off`
   (Xdebug notices on PHP 8.6 crash Vite's wayfinder plugin) and `CACHE_DRIVER=redis`
   (`FinancieroOrganization` uses tenancy cache tags; the `file` driver gives a 500 on
   `retention_schedules/create`). `.env.example` still says `file`: change it or make the code
   not need tags. Only one dev stack can run at a time (same host ports); currently the
   `document-management` compose project runs and `ica-tax` is stopped. Chromium for Playwright:
   use build 1234 under `~/.cache/ms-playwright`.
9. **Stylebook** (`/home/jhdg/ideal10/stylebook`, never edit from AMS sessions; another session owns it):
   v0.3.2 released (18efc7f). Library bugs found in AMS get reported to the session named
   "Stylebook pilot worktree", not worked around. Since 0.3.0 every table is striped and the
   scroll bar hides until the mouse reaches the edge.
10. **Decisions still open from the ICA work:** how to validate department/municipality on the
    Counter ICA portal form (DANE catalog table vs vendored list vs selects; same question as the
    DANE names in section A of the declaration form); whether to add a regime choice to that form
    (everyone defaults to "No responsable de IVA", id 2); whether the regime translation in
    `TerceroMapper` (on the `parties` branch) must move down for other portal callers; whether the
    three server rules (row 9 vs 8, deductions vs row 10, repeated activity) also apply to the Office ICA form.
11. **Dev data:** `fin_test2` is empty and returns 500; ask before loading the Cubarral dump into it.
    ICA portal request `01maz402f9nbq0zevjyqqwjdmd` is `rejected` (reset: `status='pending'`,
    null `reviewed_by`, `reviewed_at`, `review_note`); request `01maz4g9pjv1cnjhbbf2qtmrzd` is pending
    with department 51 (invalid in Financiero; valid: 41 Huila, 50 Meta).
12. **Housekeeping needing a yes:** delete `backup/*` branches (AMS and the three Financiero
    submodule clones), remove old containers/volumes/images, fast-forward the main checkout
    (`main` is behind `origin/main`, shows ` M financiero`), restack nothing else without asking,
    add `admin-command-runner` and `document-management` to the roadmap table, the `APP_SITE_DOMAINS`
    wizard gotcha on the dev-tooling branch, run `AdminSpanishTranslationsTest` and check
    `FailRunningJobOnFatalErrorTest`.
