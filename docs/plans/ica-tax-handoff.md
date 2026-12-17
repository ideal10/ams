# ICA tax: handoff

Last updated: 2026-12-17. Plan: [ica-tax.md](ica-tax.md) (approved 2026-12-17).

## Done

- The plan, the legacy ICA spec and the research snapshot are published in `docs/plans/` (this branch).
- The original `feature/ica-tax` work (33 commits, tip `cbe0b63a`) is archived on origin as `archive/ica-tax-original`.
- `docs/ica-tax-implementation-plan.md` is marked superseded by `ica-tax.md`.

## Current state

This branch is still on its OLD base. It will be rebuilt on top of the stack (plan section 1, branch #8) after the earlier branches are restacked. Until then it only carries these docs, so the plan is never only on one computer.

## Next action

Workflow 0 (plan section 7): ledger first, then restack in the plan's order:

1. `feature/treasury-transaction-interim-log`
2. `feature/entity-portals`
3. `feature/tenant-settings`
4. `feature/pdf-document-restyle`
5. `feature/ideal10-site-merge`
6. `feature/ideal10-oauth-sso`
7. `feature/parties`
8. `feature/ica-tax`

Back up every branch (`backup/<branch>-pre-restack-<date>`) and push the backup before rewriting it. Publish the documents listed in plan section 7 ("Resuming from another computer") in their owning branches, then continue with workflows A to I.

## Working agreements

- One subagent per worktree does the work; the main session supervises. Worktrees live under `.claude/worktrees/<name>`.
- Model per task: Opus for rebase conflicts with logic, ledger, engine, party writes, filing transaction, accounting, import mapping, security and all final reviews; Sonnet for CRUD, screens, Vue pages, Tailwind, PDFs, endpoints, tests and docs; Haiku for inventories, mechanical renames, translation keys and running tests.
- One test run at a time: all worktrees share one database.
- Keep each workflow under five agents unless asked otherwise.
- No AI attribution of any kind in commits or pull requests.
- A change goes in the branch that owns the feature, then branches above are restacked.
- Commit unfinished work as `wip:` with a note here; squash later. Push Financiero before AMS so submodule pointers resolve.
- Never leave needed state only in a worktree, a script or memory.

**Approved by the plan:** work on all eight stack branches and their Financiero companions; `--force-with-lease` pushes to stack branches after a backup and passing affected tests (stop and ask if the remote has commits we don't have).

**Needs a separate yes:** merging to `main`, deploying, running the import on real municipal data, deleting branches or backups.

## Resuming on another computer

1. Clone with submodules and fetch all branches.
2. Create the needed worktrees under `.claude/worktrees/`, each with its own `.env`, `vendor` and `node_modules`. Never commit `.env` files or database copies.
3. Start Sail and run the listed tests.
4. One computer at a time: confirm the first session has pushed, fetch, and compare branch tips with the "Resume here" block in `docs/plans/ideal10-ecosystem.md` (once it exists). If they differ, stop and ask. Reset nothing.

## Reading order

1. This file
2. [ica-tax.md](ica-tax.md)
3. [ica-tax-legacy-spec.md](ica-tax-legacy-spec.md)
4. [ica-tax-research.md](ica-tax-research.md) (snapshot; the plan wins where they differ)

## Test results

_None yet._

## Deviations from the plan

_None yet._
