# Fix mass persuasive-invoice PDF generation: empty chunks + opaque "failed" status

## Context

`GenerateMassPersuasiveInvoices` (`app/Private/Jobs/Treasury/GenerateMassPersuasiveInvoices.php`) mass-generates persuasive-invoice PDFs per property, concatenates them into `bundle.pdf`, zips the originals into `bundle.zip`, and exports `export.xlsx`. Two symptoms were reported: some chunks in `bundle.pdf` come out empty, and batches sometimes end in `state = 'failed'` with no visible explanation even though all output files were generated.

Investigation found two independent root causes:

1. **Queue misconfiguration allows duplicate concurrent execution.** `config/queue.php`'s `database` connection sets `retry_after => 10100` while the job's own `$timeout = 10800`. Per Laravel's documented contract, `retry_after` must exceed the longest-running job's timeout. Here it's *shorter*, so on any batch that runs past ~168 minutes, the database queue driver considers the reservation lost and lets another worker pick up the *same* job row while the original is still running (production runs multiple worker processes, per `docker/deploy/entrypoints/queue.sh`). Both executions then write PDF chunks to the same deterministic file paths (`folder = batch->id`) and one worker's cleanup (`GenerateMassPersuasiveInvoices.php:154-156`, which deletes chunk files after zipping) can race the other worker still writing/reading those same files — producing empty/corrupt chunks. The job also isn't `ShouldBeUnique`, so nothing else prevents this.

2. **Failures are swallowed silently.** `failed()` (`GenerateMassPersuasiveInvoices.php:170-173`) discards `$exception` entirely, just setting `state = 'failed'`. Nothing is persisted anywhere the UI reads. If one of the two duplicate runs crashes on a corrupted file (or any per-property `Throwable` outside the two narrowly-caught exception types aborts the whole batch), the batch's `state` flips to `'failed'` with zero trace of why — even after a sibling run already wrote valid output files.

There's an existing, near-identical precedent for capturing exceptions already in the codebase: `ProcessPropertyDataImport.php:141-148` sets `'exception' => $exception?->getMessage()` on its result model in `failed()`. We'll mirror that pattern here rather than inventing a new one.

A third, unrelated bug was also found and approved for inclusion: a batch with even one per-property `PropertyTaxCalculationException` sets `state = 'failed'` (`GenerateMassPersuasiveInvoices.php:163-167`) even though `bundle.pdf`/`bundle.zip`/`export.xlsx` were generated fine (`folder` is still populated). `Show.vue` only renders download links when `state === 'completed'` (line 113), so those valid files become invisible in the UI. Fix: show the download links whenever `generation.folder` is present, regardless of `state`.

## Changes

### 1. New migration — `exception` column
New file `database/migrations/tenant/2026_08_19_000000_add_exception_to_property_tax_persuasive_invoice_generations_table.php` (repo convention per `docs/data-tenancy-legacy.md:178` is additive migrations, later squashed into the base file in a separate chore commit — do not hand-edit the base `2026_06_02_000000_create_tenant_schema_tables.php`):
```php
Schema::table('property_tax_persuasive_invoice_generations', function (Blueprint $table) {
    $table->longText('exception')->nullable();
});
```
`down()` drops the column. Matches the existing `property_data_import_results.exception` column type (`longText`, nullable) at `2026_06_02_000000_create_tenant_schema_tables.php:592`.

### 2. Model — `PersuasiveInvoiceGeneration.php`
- Add `'exception'` to `$fillable` (after `'log_entries'`).
- Add `@property string|null $exception` to the class docblock.

### 3. Job — `GenerateMassPersuasiveInvoices.php`
- **Uniqueness**: `implements ShouldQueue, ShouldBeUnique`. Add:
  ```php
  public function uniqueId(): string
  {
      return $this->persuasiveInvoiceGeneration->id;
  }
  ```
  Introduce `private const RUN_TIMEOUT_SECONDS = 10800;` and use it for both `public int $timeout` and `public int $uniqueFor` so the two stay in sync (this doubles as the "centralize a shared constant" option from the approved plan — `$timeout` and `$uniqueFor` are the two values that must never drift apart, since `uniqueFor` guards against a stale lock expiring before the job could legitimately still be running).
- **retry_after**: bump `config/queue.php`'s `database` connection `retry_after` from `10100` to a value safely above `RUN_TIMEOUT_SECONDS` (e.g. `11000`), with a short comment noting it must stay above the longest-running job's `$timeout` (currently 10800, shared by `GenerateMassPersuasiveInvoices`, `GenerateMassAccountStatements`, `ProcessPropertyDataImport`).
- **`failed()`**: persist the exception message:
  ```php
  public function failed(Throwable $exception): void
  {
      $this->persuasiveInvoiceGeneration->update([
          'state' => 'failed',
          'exception' => $exception->getMessage(),
      ]);
  }
  ```
- **Broaden per-property catch**: add a `catch (Throwable $e)` after the existing `PropertyTaxDebtOutOfRangeException`/`PropertyTaxCalculationException` catches (lines 107-124), treating it like the calculation-error path (decrement `$consecutiveCounter`, increment `$errors`, push a `'type' => 'error'` log entry with `$e->getMessage()`). This means an unexpected failure for one property (including a dompdf rendering failure on `Pdf::save()`, which is inside the same `try` block) no longer aborts the entire batch — it's recorded and the run continues.

### 4. UI — `Show.vue`
Change the download-links block (currently `v-if="generation.state === 'completed'"`, lines 113-132) to render whenever `generation.folder` is present, independent of `state`. Keep the surrounding alert/badge logic as-is (badge stays red/"Error" for a batch with per-property errors — only the download visibility changes). Suggested shape: keep the success alert gated on `state === 'completed'`, and add the download button group separately, gated on `generation.folder`, so it appears under both the success alert and the failed alert.

### 5. Tests
- **`tests/Private/Feature/PersuasiveInvoiceGenerationJobsTest.php`**: add a test that constructs a `GenerateMassPersuasiveInvoices` job for a `PersuasiveInvoiceGeneration::create([])` batch and calls `->failed(new \RuntimeException('boom'))` directly, then asserts the reloaded model has `state === 'failed'` and `exception === 'boom'`. Mirrors the direct-`handle()`-call pattern already used in `PersuasiveInvoiceDocumentBundleTest.php:41-45` (no queue infra needed).
- **`tests/Private/Feature/PersuasiveInvoiceDocumentBundleTest.php`**: add a test with 2+ properties where the container binding for `PropertyTaxDocumentGenerationService` is swapped for a partial mock that throws a generic `\RuntimeException` for one property and behaves normally for the rest (matching the `Statute`/`Concept`/`PropertyFactory` fixture setup already used in this file, lines 25-39). Assert the job still reaches a terminal state, the successful property's PDF/bundle output still exists, and `log_entries` contains a `'type' => 'error'` entry for the failing property — proving the batch no longer aborts wholesale on an unexpected exception.
- No test for the `retry_after`/`ShouldBeUnique` config values themselves — these rely on Laravel's own framework-level locking/queue behavior, which is already covered by Laravel's test suite; we're just wiring the job into it correctly. Confirm via `php artisan tinker` reflection is unnecessary — a quick manual check that `GenerateMassPersuasiveInvoices` implements `ShouldBeUnique` and returns the batch id from `uniqueId()` is enough, done at code-review time.

## Verification
1. `vendor/bin/sail artisan test --compact tests/Private/Feature/PersuasiveInvoiceGenerationJobsTest.php tests/Private/Feature/PersuasiveInvoiceDocumentBundleTest.php`
2. `vendor/bin/sail bin pint --dirty --format agent` after all PHP edits.
3. Run the full migration on a fresh tenant DB (`vendor/bin/sail artisan migrate:fresh` in a tenant context, or however this repo's tenant migrations are normally exercised) to confirm the new migration applies cleanly.
4. Manually confirm in `Show.vue` (or via a quick Inertia page render) that a `failed` batch with `folder` set now shows the PDF/ZIP/XLSX buttons.
