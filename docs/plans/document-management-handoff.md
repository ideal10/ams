# Handoff: document management (as of 2026-12-28: implemented dark, on staging, no PR yet)

Read `document-management.md` (decisions) and `docs/document-management.md`
(the module) first.

## Where things are

- AMS `feature/document-management`, the tip of the stack, on `feature/ica-tax` (it was created on
  `feature/parties`). AMS staging deploys it. The order is in `ideal10-ecosystem.md`; tips, pins, backups and
  the last test results are in `stack-handoff.md`.
- Financiero: what it needs is on `main` (`6cc593c0e`, "host the MIPG module of AMS and serve it the employees").
  Deploy it before turning the feature on.

## Checked

- 223 tests of the module and of what it touches (permissions, audit, morph map,
  features, navigation, entity settings): pass. Later full runs: `stack-handoff.md`, "Tests".
- Pint, the Vite build and commitlint pass. The type check has the 220 errors it
  had before this branch, none in its files.
- The prints were rendered and looked at.

## Not checked

- **No page was opened in a browser.** Walk through it once: schedule, file,
  closing, loan, transfer, elimination.
- Nothing ran against a real Financiero: the tests fake its answers.

Focused tests, with their own database:

```
docker exec -u sail -e DB_HOST=mariadb-testing -e DB_DATABASE=testing_docs ams-laravel.test-1 bash -lc 'cd /app/.claude/worktrees/restack && php artisan test --parallel --processes=6 --compact --filter="DocumentManagement|RetentionSchedule|ColombianHolidays|RoutePermission|AuditCoverage|MorphMap|TenantFeature|Navigation"'
```

## Judgement calls

- **Access closes when Financiero is down**, instead of showing everything.
- **500 files at most** in a transfer, an elimination and the inventory in PDF:
  with 1,500 the print ran out of memory. Financiero has no such limit.
- Requests go as JSON, and as a form only with files: PHP drops the fields over
  `max_input_vars` (1,000), which a long transfer passes.
