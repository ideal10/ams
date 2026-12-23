# Document Management

The Office module that keeps the entity's archive, from the retention schedule
to the elimination, following the Acuerdo AGN 001 de 2024. It was ported from
Financiero's `Modules\Mipg\GestionDocumental`, whose guides
(`financiero/docs/es/mipg/`) explain each rule for its users. The Spanish
summary is `docs/es/gestion-documental.md`.

## Turning it on

It lands dark behind `TenantFeature::DocumentManagement`, which requires
`financiero-main-line`. Off: its routes answer 404, there is no menu entry and
nothing is asked to Financiero.

1. Deploy a Financiero with `api/organization.php` (its `main` line).
2. Migrate the tenant and run `php artisan office:sync-permissions`: existing
   tenants do not have the module's permissions yet.
3. `php artisan tenants:feature document-management --tenant=<id> --on`.
4. Give `mipg.archive.keep` to whoever keeps the archive, and
   write the identification number of each user, which is what ties them to
   their position in Financiero.

The archive starts empty: nothing is imported from Financiero, whose own
screens stay as they are. The two archives do not know each other.

### Inside Financiero

Financiero hosts the module in one page, `/ams-mipg`, reached
from its own menus: the screens in Herramientas MIPG, and the schedules and places in
Parametrización (its `docs/ams-modules.md`). There the AMS navigation bar is left out. Whoever opens it is signed in
with the mirror of their Financiero user. A user AMS did not have starts with
`OFFICE_EMBED_DEFAULT_ROLE`, **super admin by default, who is a keeper of the
archive and manages every file**: set a narrower role before giving the menu entry
to the staff.

## Where things are

It is part of the MIPG module (`/office/mipg/document_management`), as property
tax is of Treasury. The next MIPG screens go beside it; the module's index is
behind the same feature while there is nothing else.

| | |
|---|---|
| Models, enums, exceptions | `app/Office/{Models,Enums,Exceptions}/Mipg/DocumentManagement` |
| Rules | `app/Office/Services/Mipg/DocumentManagement` |
| Controllers, routes | `app/Office/Http/Controllers/Mipg/DocumentManagement`, `routes/office/web/mipg.php` |
| Pages, components, styles | `resources/js/office/pages/mipg/document-management`, `resources/js/office/components/document-management`, layout `DocumentManagement.vue` |
| Prints | `resources/views/pdf/document-management` |
| Tests | `tests/Office/Feature/Mipg/DocumentManagement` |

- `…Writer` services are the only ones that write: each one locks, checks,
  saves and audits in one transaction. `…Catalog` services read.
- Refusals are a `DocumentManagementException`, whose texts are in
  `lang/es_CO/exceptions.php`. Writes answer JSON (`message`, `id`).
- A record is addressed by its number (`2026-00012`), never by its id.

### Look of the pages

They look like Financiero's, on purpose: the page stays still and one block
scrolls, with its panels, buttons and greens. The `dm-` classes live under the
module's layout and touch no other page. `ResourceTable` and `FormPage` are not
used here. The scrolling block (`dm-scroll`, `dm-table-wrap` or `dm-tab-pane`)
must be a direct child of the layout.

## Who sees what

`ArchiveAccess` decides it, from the positions `FinancieroOrganization` reads
live from Financiero (kept five minutes):

- an employee sees and manages the files of the dependencies they work in, and
  the ones they opened; access given by a colleague is only to read;
- a reserved file is only seen by who opened it and who was given access;
- the keeper (`archive.keep`) sees every file, but reads the documents of a
  reserved one only with access.

A file the person may not see answers 404. **When Financiero does not answer,
access closes**: each person is left with the files they opened or were given,
the keeper keeps seeing all, and what needs a dependency or an employee is
refused with a message.

## The cycle

| Step | Rule worth knowing |
|---|---|
| Retention schedules | Draft, in force, historical. A file is closed with the table in force on its closing day, which fixes its years and final disposition |
| Files | Paper and electronic documents; the electronic ones are stored with their SHA-256 in the tenant's private disk. A document is withdrawn with a reason, never deleted |
| Loans | Only paper. In the central archive only the keeper attends them |
| Transfers | Primary to the central archive, secondary to the historical one. The keeper accepts or returns each file |
| Eliminations | Proposal, 60 business days published (`ColombianHolidays`), observations answered, record of the committee, execution. Needs the table's RUSD registry |

`ArchiveProcesses` keeps a file from being in two things at once: its checks run
inside the transaction that locked the file. An execution deletes the files
from the disk only after it is saved; what could not be deleted is tried again
from the same page.

## Limits

- A transfer, an elimination or the inventory in PDF takes up to 500 files
  (`ArchivePdf::MAX_FILES`), because of dompdf's memory; a PDF that long takes
  the better part of a minute. The inventory in Excel has no limit.
- An upload takes as many files as PHP's `max_file_uploads` (20 by default).
- **The formats of the retention table, the classification chart and the
  inventory were not compared with annexes 3, 5 and 6 of the Acuerdo AGN 001 de
  2024.** They have Financiero's columns.
