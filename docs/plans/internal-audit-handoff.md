# Handoff: internal audit (as of 2026-12-28: implemented dark, on staging, no PR yet)

Read `docs/internal-audit.md` first.

## Where things are

- AMS `feature/document-management`, from "add the internal audit feature, permissions and roles" on. It arrives together with
  document management; each has its own feature.
- Financiero: on `main` (`3adac2b02`, "hand the processes and the internal audit over to AMS").

## Not checked

- **No page was opened in a browser.** Walk through it inside Ideal 10 with three
  users (head, auditor, auditee): bring the processes (`dfu:quality`), edit one and see it in
  Documentos de Calidad, plan, audit, letters, finding, answer, improvement plan,
  report, verification.
- Nothing ran against a real Financiero: the tests fake its answers. Its migration
  ran only on test databases.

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
