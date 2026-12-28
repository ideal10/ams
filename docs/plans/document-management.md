# Plan: document management in AMS

The archive module of Financiero (`Modules\Mipg\GestionDocumental`, 2026-12-22)
in AMS, on `feature/document-management`, stacked on `feature/ica-tax`. The
module itself is described in `docs/document-management.md`; its status, in
`document-management-handoff.md`.

## Decisions (user, 2026-12-23)

| Topic | Decision |
|---|---|
| Dependencies, positions, employees | Read live from Financiero (`api/organization.php`); AMS keeps no catalog of them, only a copy of the names on each file |
| Bringing documents from other Ideal 10 modules | Not for now |
| Data | AMS starts empty, without importer |
| Financiero's screens | They stay. Showing AMS's inside Financiero would be an iframe, as property tax; not done |
| Look | The same as Financiero: still page, one scrolling block, its greens |
| Landing | Dark, behind `document-management`, which requires `financiero-main-line` |

## Phases, one commit each

Base, retention schedules, places, files, inventory, loans, transfers, final
disposition and documentation. All done on 2026-12-23.

## Left out

- Comparing the formats with annexes 3, 5 and 6 of the Acuerdo AGN 001 de 2024.
- «Traer de Ideal 10», an importer and the iframe inside Financiero.
- Using `parties` for the third party of a file: it is still searched in
  Financiero (`api/terceros-search.php`) and copied.
