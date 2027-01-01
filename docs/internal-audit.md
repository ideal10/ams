# Internal Audit

The Office module with which the internal control office of the entity evaluates
it, as the MECI asks: audit universe, annual plan, audits, findings, reports,
improvement plans and the reports of the law. It follows the guide of internal
audit of Función Pública (v5, July 2026), its technical annex of improvement
plans, the Ley 87 de 1993 and the Decreto 1083 de 2015. The Spanish summary for
its users is `docs/es/auditoria-interna.md`.

It is not `office.audit`, which records who changed what. In code this module is
always `InternalAudit`.

## Turning it on

It lands dark behind `TenantFeature::InternalAudit`, which does not need document
management. Off: its routes answer 404 and nothing is asked to Financiero.

1. Deploy a Financiero with `api/quality-processes.php` and
   `api/quality-processes-save.php`, whose health reports `quality`. Its migration
   adds `calprocesos.ams_id`.
2. Migrate the tenant and run `php artisan office:sync-permissions`.
3. **Set a narrow `OFFICE_EMBED_DEFAULT_ROLE`** and review the users already
   mirrored. It is super admin by default: whoever is audited would see the
   working papers and could change everything.
4. Give the roles and write the identification number of each user, which is what
   ties an auditee to their units.
5. `php artisan tenants:feature internal-audit --tenant=<id> --on`.
6. Back up `calprocesos` and run
   `php artisan dfu:quality --tenant=<id> --user=<identification>`, first with `--dry-run`.

## The processes

`quality_processes` (`Mipg/Processes`) belongs to AMS. Bringing them copies every
process of Financiero with its number and hands them over: from then on its old
screens are closed, and each save here also writes `calprocesos`, which the
quality documents and the process map of Financiero still read. If Financiero
does not answer, or does not report `quality`, AMS does not save. The copy goes when those screens are
migrated. See `financiero/docs/es/mipg/procesos.md`.

## Where things are

| | |
|---|---|
| Models, enums, exceptions | `app/Office/{Models,Enums,Exceptions}/Mipg/InternalAudit` |
| Rules | `app/Office/Services/Mipg/InternalAudit` |
| Controllers, routes | `app/Office/Http/Controllers/Mipg/InternalAudit`, `routes/office/web/internal_audit.php` |
| Pages, components | `resources/js/office/pages/mipg/internal-audit`, `resources/js/office/components/internal-audit`; layout and `dm-` styles of document management |
| Prints | `resources/views/pdf/internal-audit` |
| Tests | `tests/Office/Feature/Mipg/InternalAudit` |

- `…Writer` services are the only ones that write: each one locks, checks, saves
  and audits in one transaction. `AuditLock` says who may write an audit and in
  which step. `…Catalog` services read.
- Inject writers, and whatever needs `InternalAuditAccess`, in the controller
  method and not in its constructor: the routes are listed without a user.
- Refusals are an `InternalAuditException`, whose texts are in
  `lang/es_CO/exceptions.php`.
- Files go through `InternalAuditFiles`: stored first, removed if the write fails.

## Who does what

| Permission | Role | |
|---|---|---|
| `mipg.internal_audit.direct` | Head of internal control | Universe, plan, approvals, letters, deciding findings, issuing reports |
| `mipg.internal_audit.audit` | Internal auditor | Works on the audits of their team; opinion on improvement plans and verification |
| `mipg.internal_audit.view` | | Reads |
| `mipg.internal_audit.respond` | Auditee | Mis Auditorías: only what they answer for |

An auditee is recognised by the identification number, as responsible or
delegate. They never see a working paper, a draft finding or a report that is not
issued; what belongs to others answers 404.

## The cycle

| Step | Rule worth knowing |
|---|---|
| Annual plan | Weighted criteria that add up to 100 %. What a norm requires enters without a priority. Late approval or missing days only warn |
| Planning | The programme is approved with both letters signed, or the scope limitation written, and the declaration of conflicts of each auditor |
| Execution | Controls designed at 70 % or more are tested; the others get substantive tests. Somebody else than its author reviews a paper, except the head who audits alone |
| Findings | Communicated together, answered by the unit, then confirmed or withdrawn with a reason |
| Improvement plan | Before the report. Internal control gives an opinion and never approves (Ley 87, art. 12): the record of the committee does. Up to 52 weeks unless explained; one change only, not within the last 30 business days nor past 18 months |
| Report | One text, printed executive and detailed (table 25). `snapshot` keeps what an issued one said; a correction is another version |
| Follow-up | Only internal control closes an action. Effectiveness: half the goal and the term, half the finding not coming back. The last one closes the plan and its issued audit |

The rules of the actions are in `ImprovementRules`. The catalogue of law reports
begins with `LegalReportCalendar::defaults()`: its days marked as suggested come
from no norm, and each entity confirms them.

## Not included

Institutional risk map, FURAG survey, quality assessment of the audit activity,
e-mails, and importing earlier audits. A signature in the system keeps user,
moment and accepted text; it is not a certified digital signature.
