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

## Decisions (2026-12-28)
- Fidelity: pixel-close CS3 sheet from 800px up; under 800px the rows stack and nothing scrolls sideways.
- Only the Tailwind design (`resources/js/counter/tailwind/pages/ica-tax/Form.vue`) is rewritten. The Bootstrap `pages/ica-tax/Form.vue` is untouched; **drop it when the `counter-restyle` flag goes away.**
- Rows 1 to 40 are all on the form. Computed rows are read-only and fill from `declarations.preview`, including sanctions (31), discount (36) and interest (37).
- Sections F (signatures) and the QR block stay on the declaration page.
- Validation: `SaveCounterDeclarationRequest` (Counter only) now refuses row 9 above row 8, deductions (rows 11 to 15) above row 10, and a repeated economic activity. The form shows the same messages as hints; the server stays authoritative. The Office request is unchanged.
- Amounts: typed rows mask thousands separators while typing (es-CO); the model sent to the server is raw digits.
- Header: the preview returns `due_on` from the due-date calendar and the header shows it. Department and municipality stay as DANE codes in section A, because the repo has no DANE catalog; names need a seeded lookup table or a vetted DANE list first. "Número de formulario" keeps "Se asigna al presentar".

## Mapping: CS3 field to FormLine and request key
Row numbers are the same in CS3 and `FormLine` (8 to 40). Typed rows are `FormLine::inputs()`, sent as `amounts.<line>`.

| CS3 | Row | FormLine / request key | On the page |
|---|---|---|---|
| `RAZSOC`, `TIPIDENTIF`, `IDENTIF`, `DIV`, `DIREST`, `DEPARTAMENTODCL`, `MUNICIPIODCL`, `TELNOTI`, `EMAIL`, `NESTABL`, `TIPERS` | 1 to 7 | none; `taxpayerSheet` prop (party and establishments) | read-only; department and municipality as codes, as AMS has no DANE names |
| `ANOGRAV` | header | `fiscal_year` | input (disabled when editing) |
| `TIPODCL` | option of use | none (the Counter only files initial returns) | disabled radios, "inicial" marked |
| `tipo_impuesto` (not a field) | header | `activity_type` | select |
| `ACTING` 8, `ACTDEDFUEMUN` 9, `ACTDED` 11, `ACTEXP` 12, `ACTVEN` 13, `ACTEXC` 14, `TOTEXEN` 15 | 8, 9, 11 to 15 | `amounts.8,9,11..15` | inputs |
| `ACTINGMUN` 10, `ACTBAS` 16 | 10, 16 | `INCOME_IN_MUNICIPALITY`, `TAXABLE_INCOME` | read-only |
| `ACTCOD1..25`, `ACTING1..25` | 17 | `activities.*.economic_activity_id`, `activities.*.income` | picker and input; 3 rows, up to 25 |
| `ACTTAR1..25`, `VLRICA1..25` | 17 | none; preview `activities[].rate_per_mil`, `.tax` | read-only |
| `ACTBAST`, `VLRICAT` | 17 | client sum of incomes; `ACTIVITIES_TAX` | read-only |
| `ENERBASE` 18, `ENERTOTIMPCAR` 19 | 18, 19 | `amounts.18`, `amounts.19` | inputs |
| `VLRICA` 20, `VLRAYT` 21, `VLRUNDADI` 22, `SOBBOMB` 23, `SOBSEG` 24, `TOTIMPCAR` 25 | 20 to 25 | concept lines, `TOTAL_TAX` | read-only (CS3 lets 21 and 22 be typed; AMS works them out from concepts) |
| `EXENICA` 26, `RETTER` 27, `AURETICA` 28, `ANTPERDEC` 29, `ANTPICA` 30, `MENSDOFAV` 32 | 26 to 30, 32 | `amounts.26..30,32` | inputs (CS3 disables 26, 28, 30, 32; AMS types them, and prefills 27, 28, 29 and 32 when left blank) |
| `TOTSAN` 31 | 31 | `SANCTIONS` | read-only |
| `TOTIMPCAR2` 33, `SDOFAV` 34, `TOTSDOCAR` 35, `DESCPRONTO` 36, `INTOMORA` 37, `TOTSDOCAR2` 38 | 33 to 38 | same-named lines | read-only |
| `TOTPAGVOL` 39 | 39 | `amounts.39` | input (CS3 disables it) |
| `TOTPAG` 40 | 40 | `TOTAL_WITH_VOLUNTARY` | read-only |

CS3 fields AMS has no line for, and so are not on the page: consortium (`IsCons`) and autonomous trust (`IsPatr`) flags; sanction kind boxes (`IsSanExt`, `IsSanCor`, `IsSanIne`, `IsSanOtr`, `SANOTRDES`); "sin pago" (`SINPAGOCHECK`); voluntary payment destination (`DESAPO`); due date (`FECHVENC`, kept by the service); correction number and date (`DclIdCorr`, `DclFecCorr`); signatory, accountant and auditor fields (`NOMREPLEG`, `NOMREVFISC`, `NUMTARPROF`, ...); per-activity CIIU/municipal split (`ACTCIU`, `ACTCODMUN`).

Where CS3 and the engine disagree, the page follows the engine: row 16 subtracts rows 11 to 15 (CS3's label says "menos 1"), interest and discount come from the engine's dated rules, and nothing copies the `NaN` discount dates.

Client hints: the server enforces non-negative amounts, a chosen activity and an income per activity row, plus (since the decisions above) rows 9 and 10, the deductions and repeated activities. All of them show on the row.
