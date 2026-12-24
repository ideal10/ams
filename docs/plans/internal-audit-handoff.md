# Handoff: internal audit (as of 2026-12-23: implemented dark, local, not pushed)

Read `docs/internal-audit.md` first.

## Where things are

- AMS `feature/document-management`, from `a739a9e3` on. It arrives together with
  document management; each has its own feature.
- Financiero `main`: `8b0dc7caa8` (processes handed over to AMS) and the MECI menu.
  Not pushed. The submodule pointer was not moved.

## Not checked

- **No page was opened in a browser.** Walk through it inside Ideal 10 with three
  users (head, auditor, auditee): bring the processes (`dfu:quality`), edit one and see it in
  Documentos de Calidad, plan, audit, letters, finding, answer, improvement plan,
  report, verification.
- Nothing ran against a real Financiero: the tests fake its answers. Its migration
  ran only on test databases.
- The full suites were not run.

## Judgement calls

- The improvement plan comes before the report, as the guide says, and the detailed
  one prints it. A report may go without it only with a written reason.
- The head who audits alone needs no other reviewer: small entities have one person.
- The MECI options show for every entity; AMS answers 404 while the feature is off.
- The days of the law reports that no norm fixes are written as suggested.

## Next

Documentos de Calidad and the process map were ported on 2026-12-24
(`docs/quality-documents.md`). `calprocesos` stays until they are in production and
the old screens of Financiero are retired.
