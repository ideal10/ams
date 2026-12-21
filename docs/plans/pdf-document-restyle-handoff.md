# Handoff: PDF document restyle (as of 2026-12-21: restacked onto admin-command-runner, landed dark behind `pdf-document-restyle`, pushed, no PR yet)

Read `docs/plans/ideal10-ecosystem.md` for the stack and the approvals, and `docs/treasury-property-tax.md` ("PDF Templates (Document Kit)") for how the kit works. This note tells a new session where things are and what to do next.

## 1. Where things are
- Worktree `.claude/worktrees/pdf-document-restyle`, branch `feature/pdf-document-restyle`, pushed at the tip of this note's commit. No PR yet.
- Stack, updated 2026-12-21 (the roadmap on branch 1 still shows the older order; fold this in when branch 1 next changes for real):
  `feature/treasury-transaction-interim-log` -> `feature/entity-portals` -> `feature/tenant-settings` -> **`feature/admin-command-runner`** (new, see section 4) -> `feature/pdf-document-restyle` (this branch) -> `feature/ideal10-site-merge` -> `feature/ideal10-oauth-sso` -> `feature/parties` -> `feature/ica-tax`.
- Backup: `backup/pdf-document-restyle-pre-restack-2026-12-21` (pushed) is the pre-restack tip `60355c71`, still based on the old `main` `f53b900e`. Do not delete it without asking.
- Running tests: ParaTest on every thread against `mariadb-testing`, with this worktree's own database:
  `docker exec -u sail -e DB_HOST=mariadb-testing -e DB_DATABASE=testing_pdf_document_restyle ams-laravel.test-1 bash -lc 'cd /var/www/html/.claude/worktrees/pdf-document-restyle && php artisan test --parallel --processes=$(nproc) --compact [--filter=...]'`
  - After a server restart, run `php artisan migrate:fresh --seed --no-interaction --force --env=testing` with the same `-e` flags first.
- Last full suite (2026-12-21): 1586 tests OK, plus the one PHPUnit notice that predates this branch.

## 2. What the restack did
The 15 original commits were replayed onto `feature/admin-command-runner` and carried over to the Office and Counter names (`App\Office`, `App\Counter`, `tests/Office`, `office.*` and `counter.*` routes, `OfficeUser`) and to `$entitySettings` for the entity's business data. Every file the branch touched was checked by a fresh three-way merge (old `main`, stack, original branch); only the hand-resolved import hunks and the deliberate changes below differ.

Commits added on top:
- `test(pdf): render the document kit PDFs under the Office and Counter names` (the rendering test moved from `tests/Private`).
- `refactor(pdf): read the document issuer from the entity settings` (`DocumentIssuer::current()` reads `EntitySetting::current()`, so `tenant-settings` picks the copy).
- `feat(pdf): keep the v0.1 treasury PDFs until pdf-document-restyle is on` (`TenantFeature::PdfDocumentRestyle`, `App\Services\Pdf\DocumentView`, the v0.1 copies under `resources/views/pdf/classic`, `ClassicDocumentPdfRenderingTest`, `PdfDocumentRestyleFlagTest`).
- `docs(treasury): describe the pdf-document-restyle flag and the classic PDF views`.

What stays changed with the flag off: the citizen clearance certificate download on the Counter property page (new, renders the classic certificate), the removal of the orphaned `paz_y_salvo` and `InvoiceBundle` views, and the custom dompdf driver (it only stamps page numbers on kit documents).

## 3. Next steps
1. Restack `feature/ideal10-site-merge` onto this branch. Its Admin pages convert the command runner pages to Tailwind (section 4).
2. When every tenant has `pdf-document-restyle` on, delete `resources/views/pdf/classic`, `DocumentView` and the classic test.
3. PRs, merges and deploys still need a separate yes (roadmap, "What is approved and what is not").

## 4. The Admin command runner (`feature/admin-command-runner`)
Asked for on 2026-12-21: run artisan commands and PHP scripts from Admin without a shell on the VPS. The user picked "artisan + PHP, no raw shell" and the place after `tenant-settings`.
- Off unless `ADMIN_COMMAND_RUNNER_ENABLED=true`; `ADMIN_COMMAND_RUNNER_USERS` limits it to some Admin usernames. Every run asks for the password, goes through the queue (a worker must be running) and is kept in `admin_command_runs`. Described in `docs/architecture.md` ("Command runner").
- Built in today's Bootstrap Admin; site-merge converts it with the rest of Admin.
