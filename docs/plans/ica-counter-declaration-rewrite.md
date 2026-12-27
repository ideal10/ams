# ICA tax: rewrite the Counter declaration page to match the CS3 national form

## Starting point
- The Counter form today is a card layout: a few header fields, a flat list of "renglones" as plain inputs, and a totals card, in `resources/js/counter/pages/ica-tax/Form.vue` with `useIcaDeclarationForm.ts`.
- It exists twice, in `pages/` (Bootstrap) and `tailwind/pages/` (Tailwind); the two files differ, so both designs need the same rewrite.
- The calculation is already done server-side by `IcaDeclarationEngine`, behind the `declarations.preview` route; the rewrite keeps that and changes only the page.
- The reference is `~/ideal10/cs3-reference/reference/`: README, `data/fields.csv` (368 fields), `form-template.html`, `form.css`, `tokens.css` and the screenshots.

## What the new page should be
- A single sheet that looks like the printed national form 300: header block, then sections A to F in the same row order (rows 1 to 40), with the vertical section titles, row numbers and the 12-column grid.
- Same palette and field states as the reference (editable, focused, disabled, error), taken from `tokens.css`, scoped to this page so the rest of the Counter is untouched.
- Section C keeps three activity rows and adds one per click up to 25, picked through a searchable activity picker, not free typing.
- Rows the engine works out are read-only and fill from the preview as the taxpayer types; typed rows follow `FormLine::inputs()`.
- Sections E and F, the QR/verification block and the signature area stay with the existing show, sign and slip pages; this page is the draft editor.

## Decisions to confirm before work starts
- Do we copy the CS3 look closely, or only its structure and row order in the Counter's own style? The reference warns it is not phone-friendly (it scrolls sideways under 800px).
- The reference has oddities (the README lists seven, such as the row 16 label and the `NaN` discount dates). I propose following AMS's engine rules and not copying those bugs.
- Which of the two designs is live on the Counter, and may we drop the other copy of these six pages?
- Are sanctions, discount and interest shown to the taxpayer as read-only preview rows, as the engine already prohibits staff-only inputs on the Counter?

## Steps
1. Read `docs/plans/ica-tax-legacy-spec.md` and `ica-tax-handoff.md` for rules that must not change, and `IcaTaxPortalTest` for the contract this page must keep.
2. Map the reference fields to `FormLine` numbers and the request keys; list any CS3 field AMS has no line for (for example per-activity tariff display, row 18 kW).
3. Build the shared pieces first: a form-sheet layout, section and row components, the activity picker, and the page-scoped tokens.
4. Rewrite `Form.vue` (both designs) on those pieces, keeping `useIcaDeclarationForm` and the routes as they are.
5. Add client-side hints from the reference's validations only where the server also enforces them (deductions not above row 10, no repeated activity code).
6. Extend `IcaTaxPortalTest` for the changed props only; run the Counter ICA tests and a Playwright visual capture against the reference screenshots.
7. Work in the `ica-tax` worktree through an agent, in small commits, with no push until you say so.

## Out of scope
- Changing the engine, the registration flow, the taxpayer and declaration show pages, or payment slips.
- Importing CS3 data or code; the reference is for layout and row behaviour only.
