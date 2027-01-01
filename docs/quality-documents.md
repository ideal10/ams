# Quality Documents and Process Map

The procedures, formats, manuals and policies of each process of the entity, with
every version they had, and the map of the processes. Ported from the `meci-*`
screens of Financiero. The guide for its users is
[Documentos de Calidad](./es/documentos-calidad.md).

It lands dark behind `TenantFeature::QualityDocuments`. The processes open with
this feature or with `InternalAudit`.

## Turning it on

1. Deploy a Financiero with `api/quality-documents.php` and
   `api/quality-document-file.php`, whose health reports `quality` (it takes the
   processes), then AMS.
2. `tenants:migrate`, then `office:sync-permissions` for the role `quality_manager`.
3. `php artisan tenants:feature quality-documents --tenant=<id> --on`.
4. Bring the data. It has no button on purpose: who installs the module runs it.

```bash
vendor/bin/sail artisan dfu:quality --tenant=<id> --dry-run --report=storage/app/quality.json
vendor/bin/sail artisan dfu:quality --tenant=<id> --user=<identification>
vendor/bin/sail artisan dfu:quality --tenant=<id> --verify
```

It brings the processes, handing them over (see [Internal Audit](./internal-audit.md)),
then the documents and their files. `--only` runs one section. It can be repeated.
Findings go to `dfu_migration_log`; the exit code is 2 when there are some, 1 when it
failed or `--verify` found differences. A dry run writes nothing in Financiero either.

## Financiero keeps its own

The documents are copied, not handed over: Financiero is only read, and **neither its
tables nor its screens are removed**. Nothing is synchronized afterwards, so an entity
must work in one of the two. The import can be repeated: it adds the codes that are
missing and never changes the ones here, except to give a process to a document whose
process was brought after it.

Files are copied afterwards, five at a time, and `legacy_file` holds the name of
the ones still to come. One that Financiero no longer has leaves the version without a
file. Many documents of Financiero lost their row of `callistadoc`; they arrive without
version, date or responsible (see `docs/es/mipg/documentos-calidad.md` there).

## Rules

- The code is `{process prefix}-{DANE code}-{type prefix}-{sequence}` and never changes.
  The sequence is per process and type, under a lock on the process. The DANE code comes
  with the import (`quality_document_settings`), so nothing is created before it.
- Versions are two numbers compared as numbers (1.10 after 1.9). A new one must be
  greater and keeps the ones before it; Financiero overwrote them.
- Correcting changes the document and its latest version, and replaces its file only
  when another is given. The process changes only when the document has none.
- `in_improvement` still applies; the next version makes it `current` again. A
  document is repealed with a reason, never deleted.
- The type with the prefix `PO` asks which policy it is, so that prefix is fixed.

## Where things live

| What | Where |
|---|---|
| Models, writer, importer, catalog | `app/Office/{Models,Services}/Mipg/QualityDocuments` |
| Reading Financiero | `App\Office\Services\Financiero\FinancieroQualityDocuments` |
| Files | `quality-documents/` of the private disk, through `ArchiveStorage` |
| Pages | `resources/js/office/pages/mipg/{process-map,quality-documents,quality-document-types}` |
| Tests | `tests/Office/Feature/Mipg/QualityDocuments` |
