# v0.1 Feature Parity (Cartera, IGAC Imports, Legal Notifications) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Close the four confirmed v0.1→v0.2 feature gaps: (1) make `MassAccountStatementGeneration`/`MassInvoiceGeneration` a true replacement for v0.1 `cartera_predials`/`factura_masivas` by actually applying debt/year filters and exporting owner+concept detail, (2) re-implement the entire v0.1 IGAC import (R1 annual, R2 annual stratum, RES resolutions) as a v0.2 feature built on `PropertyDataImportResult`, (3) re-implement the legal-notification features that consumed v0.1 `facturas_masivas` (resolution browsing, bulk PDF printing), and (4) re-implement v0.1 `facturas_persuasivas` as the `PersuasiveNotice` document type.

**Architecture:** Four independent phases, each shippable on its own. Phase 1 extends `PropertyTaxDocumentGenerationService` and the two mass-generation jobs/exports. Phase 2 adds a parser/applier/job/controller/UI stack under a new `PropertyDataImport` service namespace, writing audit rows to the existing `property_data_import_results(+_details)` tables. Phase 3 adds a bundle-generation job + notifications browsing page on top of mass invoice generations. Phase 4 adds `PersuasiveNotice` as a third assessment-backed document type alongside `Invoice` and `AccountStatement`.

**Tech Stack:** Laravel 13 (PHP 8.5), Inertia v3 + Vue 3 + Wayfinder, Spatie Laravel-PDF (dompdf driver), PhpSpreadsheet, PHPUnit 13 (`Tests\TenantTestCase` + `RefreshDatabase`). Run all artisan/php commands through `./vendor/bin/sail`.

---

## Context for the implementing engineer (read first)

**v0.1 reference code lives at `/home/jhdg/ideal10/ams-main/` (read-only).** Key v0.1 sources:

| v0.1 file | What it does |
|---|---|
| `app/Jobs/Tesoreria/GenerateCarteraPredial.php` | Debt-portfolio CSV: per-property/per-year rows incl. owner, address, per-concept amounts; skips properties with debt below `min_deuda`; rural/urban filters |
| `app/Jobs/Tesoreria/GenerateFacturaMasiva.php` | Mass invoicing CSV with a legal "resolución" consecutive per property; `vigencias` (year-count) + `min_deuda` filters |
| `app/Http/Controllers/Tesoreria/NotificacionesController.php` | Browses `facturas_masivas` rows grouped by resolución; prints one PDF per resolución and combined PDFs per range ("lote") |
| `app/Jobs/Tesoreria/PredialIgacUpdateJob.php` | IGAC **annual** files: R1 (full census: owner, address, areas, appraisal — line widths 312/297) and R2 (stratum only, same widths); audit rows in `predial_igac_updates(_details)` |
| `app/Http/Controllers/Tesoreria/UpdateIgacController.php` | IGAC **RES** resolution files (410-char lines, CP1252): each line cancels (`C`) or inscribes (`I`) a property mid-year; ran synchronously in the request; audit JSON in `resoluciones_igac` |

**Known v0.2 state:**
- `GenerateMassInvoices` / `GenerateMassAccountStatements` (`app/Private/Jobs/Treasury/`) validate and store `minimum_debt`, `maximum_debt`, `from_year`, `to_year` but **never apply them** — this is the core bug.
- `PropertyTaxDocumentGenerationService::generateInvoiceForProperty()` already supports `?array $filter_years`; the account-statement path does not.
- `property_data_import_results` + `property_data_import_result_details` tables and models exist (populated only by `MigrateDFU`); `PropertyDataImportResult::readableType()` already anticipates types `igac_r1`/`igac_res`. Migrated legacy rows carry raw v0.1 types `r1`/`r2` — `readableType()` currently **throws** on them.
- Invoice PDFs render via `Spatie\LaravelPdf\Facades\Pdf::view('pdf.treasury.property-tax.Invoice', [...])->driver('dompdf')` (see `InvoiceController::download`, `app/Private/Http/Controllers/Treasury/PropertyTax/InvoiceController.php:80-95`).
- Dead carried-over legacy code exists and must NOT be extended: `app/Private/Http/Controllers/Treasury/{CarteraPredialController,FacturaMasivaController,NotificacionesController}.php`, `app/Private/Jobs/Treasury/{GenerateCarteraPredial,GenerateFacturaMasiva,PredialIgacUpdateJob,ProcessResIgac}.php`, the `/* ... */` route block at the bottom of `routes/private/web/treasury.php`, and Vue pages under `resources/js/private/pages_/`. Task 16 deletes them.

**Conventions:** English domain names; Spanish only in UI strings. Follow `docs/backend-guide.md` / `docs/frontend-guide.md`. Controllers use `INERTIA_PREFIX`/`ROUTE_PREFIX` constants. Tests extend `Tests\TenantTestCase` with `RefreshDatabase`. Commits: atomic, conventional (`feat(treasury): ...`), **no co-author trailer**. After PHP edits run `./vendor/bin/sail php vendor/bin/pint --dirty --format agent`.

---

# Phase 1 — Mass generation filters + cartera-parity exports

### Task 1: Debt-range + year filters in PropertyTaxDocumentGenerationService

**Files:**
- Create: `app/Private/Exceptions/Treasury/PropertyTaxDebtOutOfRangeException.php`
- Modify: `app/Private/Services/Treasury/PropertyTaxDocumentGenerationService.php`
- Test: `tests/Private/Unit/PropertyTaxDocumentGenerationTest.php`

- [ ] **Step 1: Write the failing tests**

Append to `tests/Private/Unit/PropertyTaxDocumentGenerationTest.php` (reuse the existing fixture style in that file — `PropertyFactory` with `hasOwners`/`hasRecords`, a `Statute` and a `RateSetting`):

```php
public function test_invoice_generation_throws_when_debt_below_minimum(): void
{
    $property = PropertyFactory::new()
        ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
        ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
        ->create();

    $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);

    RateSetting::create([
        'type' => 'property', 'value' => 10, 'divisor' => 1000,
        'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
        'statute_id' => $statute->id,
    ]);

    $service = app(PropertyTaxDocumentGenerationService::class);

    // Calculated amount is 100 (10000 * 10 / 1000); minimum of 500 must reject it.
    $this->expectException(PropertyTaxDebtOutOfRangeException::class);

    $service->generateAndPersistInvoiceForProperty(
        property: $property,
        minimum_debt: 500,
        now: Carbon::parse('2026-02-01'),
    );
}

public function test_invoice_generation_throws_when_debt_above_maximum(): void
{
    $property = PropertyFactory::new()
        ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
        ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
        ->create();

    $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);

    RateSetting::create([
        'type' => 'property', 'value' => 10, 'divisor' => 1000,
        'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
        'statute_id' => $statute->id,
    ]);

    $service = app(PropertyTaxDocumentGenerationService::class);

    $this->expectException(PropertyTaxDebtOutOfRangeException::class);

    $service->generateAndPersistInvoiceForProperty(
        property: $property,
        maximum_debt: 50,
        now: Carbon::parse('2026-02-01'),
    );
}

public function test_account_statement_supports_filter_years_and_debt_range(): void
{
    $property = PropertyFactory::new()
        ->hasOwners(1, fn () => ['fiscal_year' => 2025])
        ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'appraisal_value' => 10000])
        ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
        ->create();

    $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2025]);

    RateSetting::create([
        'type' => 'property', 'value' => 10, 'divisor' => 1000,
        'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
        'statute_id' => $statute->id,
    ]);

    $service = app(PropertyTaxDocumentGenerationService::class);

    $statement = $service->generateAndPersistAccountStatementForProperty(
        property: $property,
        filter_years: [2026],
        now: Carbon::parse('2026-02-01'),
    );

    $this->assertEquals([2026], $statement->years);

    $this->expectException(PropertyTaxDebtOutOfRangeException::class);

    $service->generateAndPersistAccountStatementForProperty(
        property: $property,
        minimum_debt: 99999,
        now: Carbon::parse('2026-02-01'),
    );
}
```

Add the import at the top of the test file:

```php
use App\Private\Exceptions\Treasury\PropertyTaxDebtOutOfRangeException;
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `./vendor/bin/sail artisan test --compact tests/Private/Unit/PropertyTaxDocumentGenerationTest.php`
Expected: FAIL — `Class "App\Private\Exceptions\Treasury\PropertyTaxDebtOutOfRangeException" not found` / unknown named parameter.

- [ ] **Step 3: Create the exception**

`app/Private/Exceptions/Treasury/PropertyTaxDebtOutOfRangeException.php`:

```php
<?php

namespace App\Private\Exceptions\Treasury;

/**
 * Thrown when a generated document's total falls outside the requested
 * minimum/maximum debt range. Mass-generation jobs treat this as a
 * "skipped" outcome rather than an error.
 */
class PropertyTaxDebtOutOfRangeException extends PropertyTaxCalculationException {}
```

- [ ] **Step 4: Extend the service**

In `app/Private/Services/Treasury/PropertyTaxDocumentGenerationService.php`:

1. Add import: `use App\Private\Exceptions\Treasury\PropertyTaxDebtOutOfRangeException;`

2. Add a private guard helper after `resolveLatestStatute()`:

```php
/**
 * @throws PropertyTaxDebtOutOfRangeException when the total falls outside the range.
 */
protected function assertDebtWithinRange(float $total, ?float $minimum_debt, ?float $maximum_debt): void
{
    if ($minimum_debt !== null && $total < $minimum_debt) {
        throw new PropertyTaxDebtOutOfRangeException(
            "Deuda total ({$total}) inferior al mínimo requerido ({$minimum_debt})."
        );
    }

    if ($maximum_debt !== null && $total > $maximum_debt) {
        throw new PropertyTaxDebtOutOfRangeException(
            "Deuda total ({$total}) superior al máximo permitido ({$maximum_debt})."
        );
    }
}
```

3. In `generateInvoiceForProperty()` add parameters `?float $minimum_debt = null, ?float $maximum_debt = null` (after `$filter_years`), and insert the guard right after `$amount` is computed and before the `Invoice::create` transaction:

```php
$this->assertDebtWithinRange($amount + $adminCharge, $minimum_debt, $maximum_debt);
```

4. Thread the same two parameters through `generateAndPersistInvoiceForProperty()` (pass-through named args).

5. In `buildAccountStatement()` add parameters `?array $filter_years, ?float $minimum_debt, ?float $maximum_debt` and, after `$assessments = $calculation_result['assessments'];`, insert:

```php
if ($filter_years !== null) {
    $assessments = array_values(array_filter(
        $assessments,
        fn (Assessment $a) => in_array($a->fiscal_year, $filter_years),
    ));
}

$total = array_reduce(
    $assessments,
    fn (float $carry, Assessment $assessment) => $carry + $assessment->total,
    0.0,
);
```

then after `$adminCharge` is resolved: `$this->assertDebtWithinRange($total + $adminCharge, $minimum_debt, $maximum_debt);`. Also change the `years` attribute of the created `AccountStatement` to derive from the filtered `$assessments` (`array_map(fn (Assessment $a) => $a->fiscal_year, $assessments)`) instead of `$calculation_result['years']`, and return the filtered `$assessments`.

6. Thread `?array $filter_years = null, ?float $minimum_debt = null, ?float $maximum_debt = null` through `generateAccountStatementForProperty()` and `generateAndPersistAccountStatementForProperty()` (pass-through named args, defaults preserve current behavior).

- [ ] **Step 5: Run tests to verify they pass**

Run: `./vendor/bin/sail artisan test --compact tests/Private/Unit/PropertyTaxDocumentGenerationTest.php`
Expected: PASS (all, including the pre-existing tests — signature changes are additive).

- [ ] **Step 6: Pint + commit**

```bash
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Exceptions/Treasury/PropertyTaxDebtOutOfRangeException.php \
        app/Private/Services/Treasury/PropertyTaxDocumentGenerationService.php \
        tests/Private/Unit/PropertyTaxDocumentGenerationTest.php
git commit -m "feat(treasury): support debt-range and year filters in document generation service"
```

---

### Task 2: Apply generation filters in both mass jobs

**Files:**
- Modify: `app/Private/Jobs/Treasury/GenerateMassInvoices.php`
- Modify: `app/Private/Jobs/Treasury/GenerateMassAccountStatements.php`
- Test: `tests/Private/Feature/MassGenerationJobsTest.php` (create)

- [ ] **Step 1: Write the failing test**

`tests/Private/Feature/MassGenerationJobsTest.php`:

```php
<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\GenerateMassAccountStatements;
use App\Private\Jobs\Treasury\GenerateMassInvoices;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Private\Models\Treasury\PropertyTax\MassInvoiceGeneration;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class MassGenerationJobsTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2025]);

        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
    }

    private function makeProperty(float $appraisal): void
    {
        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => $appraisal])
            ->create();
    }

    public function test_mass_invoices_skip_properties_below_minimum_debt(): void
    {
        $this->makeProperty(10000);   // debt = 100
        $this->makeProperty(100000);  // debt = 1000

        $generation = MassInvoiceGeneration::create(['minimum_debt' => 500]);

        (new GenerateMassInvoices($generation))->handle(
            app(\App\Private\Services\Treasury\PropertyTaxDocumentGenerationService::class)
        );

        $generation->refresh();

        $this->assertEquals(1, Invoice::where('mass_invoice_generation_id', $generation->id)->count());
        $this->assertEquals('completed', $generation->state);
        $this->assertContains('skipped', array_column($generation->log_entries, 'type'));
    }

    public function test_mass_invoices_apply_year_range(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2025])
            ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'appraisal_value' => 10000])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $generation = MassInvoiceGeneration::create(['from_year' => 2026, 'to_year' => 2026]);

        (new GenerateMassInvoices($generation))->handle(
            app(\App\Private\Services\Treasury\PropertyTaxDocumentGenerationService::class)
        );

        $invoice = Invoice::where('mass_invoice_generation_id', $generation->id)->firstOrFail();
        $this->assertEquals([2026], $invoice->years);
    }

    public function test_mass_account_statements_skip_properties_below_minimum_debt(): void
    {
        $this->makeProperty(10000);   // debt = 100
        $this->makeProperty(100000);  // debt = 1000

        $generation = MassAccountStatementGeneration::create(['minimum_debt' => 500]);

        (new GenerateMassAccountStatements($generation))->handle(
            app(\App\Private\Services\Treasury\PropertyTaxDocumentGenerationService::class)
        );

        $this->assertEquals(
            1,
            AccountStatement::where('mass_account_statement_generation_id', $generation->id)->count()
        );
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/MassGenerationJobsTest.php`
Expected: FAIL — 2 invoices/statements created instead of 1; no `skipped` log entries.

- [ ] **Step 3: Implement in both jobs**

In `GenerateMassInvoices::handle()` replace the `try` block body and add year-range resolution before the loop:

```php
use App\Private\Exceptions\Treasury\PropertyTaxDebtOutOfRangeException;
```

```php
$filterYears = ($batch->from_year || $batch->to_year)
    ? range((int) ($batch->from_year ?? 2000), (int) ($batch->to_year ?? now()->year))
    : null;
```

Inside the `each()` closure (add `$filterYears` to the `use` list):

```php
try {
    $invoice = $documentService->generateAndPersistInvoiceForProperty(
        property: $property,
        filter_years: $filterYears,
        minimum_debt: $batch->minimum_debt !== null ? (float) $batch->minimum_debt : null,
        maximum_debt: $batch->maximum_debt !== null ? (float) $batch->maximum_debt : null,
    );
    $invoice->mass_invoice_generation_id = $batch->id;
    $invoice->save();

    $log[] = [
        'type' => 'success',
        'cadastral_code' => $property->cadastral_code,
        'message' => 'Factura generada correctamente',
        'timestamp' => now()->toIso8601String(),
    ];
} catch (PropertyTaxDebtOutOfRangeException $e) {
    $log[] = [
        'type' => 'skipped',
        'cadastral_code' => $property->cadastral_code,
        'message' => $e->getMessage(),
        'timestamp' => now()->toIso8601String(),
    ];
} catch (PropertyTaxCalculationException $e) {
    $errors++;
    $log[] = [
        'type' => 'error',
        'cadastral_code' => $property->cadastral_code,
        'message' => $e->getMessage(),
        'timestamp' => now()->toIso8601String(),
    ];
}
```

Mirror the identical change in `GenerateMassAccountStatements::handle()` calling `generateAndPersistAccountStatementForProperty(property: ..., filter_years: $filterYears, minimum_debt: ..., maximum_debt: ...)`.

**Order matters:** `PropertyTaxDebtOutOfRangeException` extends `PropertyTaxCalculationException`, so its `catch` block must come first.

- [ ] **Step 4: Run tests to verify they pass**

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/MassGenerationJobsTest.php`
Expected: PASS.

- [ ] **Step 5: Pint + commit**

```bash
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Jobs/Treasury/GenerateMassInvoices.php \
        app/Private/Jobs/Treasury/GenerateMassAccountStatements.php \
        tests/Private/Feature/MassGenerationJobsTest.php
git commit -m "fix(treasury): apply debt-range and year filters in mass generation jobs"
```

---

### Task 3: Cartera-parity account statement export (detail + summary sheets)

Replaces v0.1 `GenerateCarteraPredial` CSV + `CarteraPredialResumenExport`.

**Files:**
- Modify: `app/Private/Exports/Treasury/MassAccountStatementExport.php`
- Test: `tests/Private/Feature/MassGenerationExportsTest.php` (create)

- [ ] **Step 1: Write the failing test**

`tests/Private/Feature/MassGenerationExportsTest.php`:

```php
<?php

namespace Tests\Private\Feature;

use App\Private\Exports\Treasury\MassAccountStatementExport;
use App\Private\Jobs\Treasury\GenerateMassAccountStatements;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TenantTestCase;

class MassGenerationExportsTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_statement_export_contains_owner_and_concept_columns_and_summary_sheet(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);
        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'JUAN PEREZ', 'identification_number' => '123456'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000, 'address' => 'CALLE 1 # 2-3'])
            ->create();

        $generation = MassAccountStatementGeneration::create([]);
        (new GenerateMassAccountStatements($generation))->handle(app(PropertyTaxDocumentGenerationService::class));

        $path = (new MassAccountStatementExport)->generate($generation->refresh());

        $spreadsheet = IOFactory::load(storage_path('app/'.$path));

        $detail = $spreadsheet->getSheetByName('Detalle');
        $this->assertNotNull($detail);
        $headers = $detail->rangeToArray('A1:U1')[0];
        $this->assertContains('Propietario', $headers);
        $this->assertContains('Documento', $headers);
        $this->assertContains('Dirección', $headers);
        $this->assertContains('Predial', $headers);
        $this->assertContains('Bomberil', $headers);

        $firstRow = $detail->rangeToArray('A2:U2')[0];
        $this->assertContains('JUAN PEREZ', $firstRow);
        $this->assertContains('123456', $firstRow);

        $summary = $spreadsheet->getSheetByName('Resumen');
        $this->assertNotNull($summary);
        $this->assertEquals('Vigencia', $summary->getCell('A1')->getValue());
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/MassGenerationExportsTest.php`
Expected: FAIL — sheet `Detalle` not found (current export uses the default unnamed sheet and lacks the columns).

- [ ] **Step 3: Rewrite the export**

Replace `MassAccountStatementExport::generate()` with:

```php
<?php

namespace App\Private\Exports\Treasury;

use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MassAccountStatementExport
{
    /**
     * Generate the XLSX file (detail + summary sheets) and return the storage-relative path.
     */
    public function generate(MassAccountStatementGeneration $generation): string
    {
        $spreadsheet = new Spreadsheet;

        $detail = $spreadsheet->getActiveSheet();
        $detail->setTitle('Detalle');

        $detail->fromArray([
            'Código Catastral', 'Matrícula', 'Propietario', 'Documento', 'Dirección',
            'Vigencia', 'Avalúo',
            'Predial', 'Bomberil', 'Ambiental', 'Alumbrado',
            'Total Liquidación', 'Días de Mora',
            'Int. Predial', 'Int. Bomberil', 'Int. Ambiental', 'Int. Alumbrado',
            'Total Intereses', 'Desc. Incentivo', 'Desc. Intereses', 'Total',
        ], null, 'A1');

        $row = 2;
        /** @var array<int, array{count: int, value: float, interest: float, total: float}> $totalsByYear */
        $totalsByYear = [];

        AccountStatement::where('mass_account_statement_generation_id', $generation->id)
            ->with(['assessments.details', 'assessments.record.property.owners'])
            ->each(function (AccountStatement $statement) use ($detail, &$row, &$totalsByYear) {
                foreach ($statement->assessments as $assessment) {
                    $property = $assessment->record->property;
                    $owner = $property?->owners
                        ?->sortByDesc('fiscal_year')
                        ->sortByDesc('is_main')
                        ->first();

                    $conceptValue = fn (string $type) => (float) ($assessment->details->firstWhere('type', $type)?->value ?? 0);
                    $conceptInterest = fn (string $type) => (float) ($assessment->details->firstWhere('type', $type)?->interest ?? 0);

                    $detail->fromArray([
                        $property?->cadastral_code,
                        $property?->registration_number,
                        $owner?->name,
                        $owner?->identification_number,
                        $assessment->record->address,
                        $assessment->fiscal_year,
                        $assessment->record->appraisal_value,
                        $conceptValue('property'),
                        $conceptValue('fire_department'),
                        $conceptValue('environmental'),
                        $conceptValue('street_lighting'),
                        $assessment->total_value,
                        $assessment->days_of_delay,
                        $conceptInterest('property'),
                        $conceptInterest('fire_department'),
                        $conceptInterest('environmental'),
                        $conceptInterest('street_lighting'),
                        $assessment->total_interest,
                        $assessment->total_incentive_discount,
                        $assessment->total_interest_discount,
                        $assessment->total,
                    ], null, "A{$row}");

                    $year = $assessment->fiscal_year;
                    $totalsByYear[$year] ??= ['count' => 0, 'value' => 0.0, 'interest' => 0.0, 'total' => 0.0];
                    $totalsByYear[$year]['count']++;
                    $totalsByYear[$year]['value'] += (float) $assessment->total_value;
                    $totalsByYear[$year]['interest'] += (float) $assessment->total_interest;
                    $totalsByYear[$year]['total'] += (float) $assessment->total;

                    $row++;
                }
            });

        $summary = $spreadsheet->createSheet();
        $summary->setTitle('Resumen');
        $summary->fromArray(['Vigencia', 'Liquidaciones', 'Total Liquidación', 'Total Intereses', 'Total'], null, 'A1');

        ksort($totalsByYear);
        $summaryRow = 2;
        $grand = ['count' => 0, 'value' => 0.0, 'interest' => 0.0, 'total' => 0.0];

        foreach ($totalsByYear as $year => $totals) {
            $summary->fromArray([
                $year, $totals['count'], $totals['value'], $totals['interest'], $totals['total'],
            ], null, "A{$summaryRow}");
            $grand['count'] += $totals['count'];
            $grand['value'] += $totals['value'];
            $grand['interest'] += $totals['interest'];
            $grand['total'] += $totals['total'];
            $summaryRow++;
        }

        $summary->fromArray(['TOTAL', $grand['count'], $grand['value'], $grand['interest'], $grand['total']], null, "A{$summaryRow}");

        $directory = storage_path('app/private/mass-account-statements');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $filename = $directory.'/'.$generation->id.'.xlsx';

        (new Xlsx($spreadsheet))->save($filename);

        return 'private/mass-account-statements/'.$generation->id.'.xlsx';
    }
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/MassGenerationExportsTest.php`
Expected: PASS.

- [ ] **Step 5: Pint + commit**

```bash
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Exports/Treasury/MassAccountStatementExport.php tests/Private/Feature/MassGenerationExportsTest.php
git commit -m "feat(treasury): cartera-parity detail and summary sheets in mass statement export"
```

---

### Task 4: Owner/consecutive columns in mass invoice export

**Files:**
- Modify: `app/Private/Exports/Treasury/MassInvoiceExport.php`
- Test: `tests/Private/Feature/MassGenerationExportsTest.php`

- [ ] **Step 1: Write the failing test** (append to `MassGenerationExportsTest`)

```php
public function test_invoice_export_contains_consecutive_and_owner_columns(): void
{
    Carbon::setTestNow(Carbon::parse('2026-02-01'));

    $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);
    RateSetting::create([
        'type' => 'property', 'value' => 10, 'divisor' => 1000,
        'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
        'statute_id' => $statute->id,
    ]);

    PropertyFactory::new()
        ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'ANA GOMEZ', 'identification_number' => '98765'])
        ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
        ->create();

    $generation = \App\Private\Models\Treasury\PropertyTax\MassInvoiceGeneration::create([]);
    (new \App\Private\Jobs\Treasury\GenerateMassInvoices($generation))
        ->handle(app(PropertyTaxDocumentGenerationService::class));

    $path = (new \App\Private\Exports\Treasury\MassInvoiceExport)->generate($generation->refresh());

    $sheet = IOFactory::load(storage_path('app/'.$path))->getActiveSheet();
    $headers = $sheet->rangeToArray('A1:M1')[0];
    $this->assertContains('Consecutivo', $headers);
    $this->assertContains('Propietario', $headers);
    $this->assertContains('ANA GOMEZ', $sheet->rangeToArray('A2:M2')[0]);
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `./vendor/bin/sail artisan test --compact --filter=test_invoice_export_contains_consecutive_and_owner_columns`
Expected: FAIL — no `Consecutivo` header.

- [ ] **Step 3: Update the export**

In `MassInvoiceExport::generate()` change the header row to:

```php
$sheet->fromArray([
    'Consecutivo', 'Código Catastral', 'Propietario', 'Documento',
    'Vigencia', 'Avalúo', 'Total Liquidación', 'Total Intereses',
    'Días de Mora', 'Desc. Incentivo', 'Desc. Intereses', 'Total', 'Fecha Generación',
], null, 'A1');
```

change the eager load to `->with(['assessments.record.property.owners'])`, and the row body to:

```php
$property = $assessment->record->property;
$owner = $property?->owners?->sortByDesc('fiscal_year')->sortByDesc('is_main')->first();

$sheet->fromArray([
    $invoice->consecutive,
    $property?->cadastral_code,
    $owner?->name,
    $owner?->identification_number,
    $assessment->fiscal_year,
    $assessment->record->appraisal_value,
    $assessment->total_value,
    $assessment->total_interest,
    $assessment->days_of_delay,
    $assessment->total_incentive_discount,
    $assessment->total_interest_discount,
    $assessment->total,
    $assessment->created_at?->toDateTimeString(),
], null, "A{$row}");
```

- [ ] **Step 4: Run tests, expect PASS**

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/MassGenerationExportsTest.php`

- [ ] **Step 5: Pint + commit**

```bash
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Exports/Treasury/MassInvoiceExport.php tests/Private/Feature/MassGenerationExportsTest.php
git commit -m "feat(treasury): add consecutive and owner columns to mass invoice export"
```

---

# Phase 2 — IGAC property data imports (R1, R2, RES)

New v0.2 feature replacing v0.1 `PredialIgacUpdateJob` + `UpdateIgacController`. Everything runs queued; every line is audited in `property_data_import_result_details`.

### Task 5: Import type enum + model updates

**Files:**
- Create: `app/Private/Enums/Treasury/PropertyDataImportType.php`
- Modify: `app/Private/Models/Treasury/PropertyDataImportResult.php`
- Test: `tests/Private/Unit/PropertyDataImportTypeTest.php` (create)

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Private\Unit;

use App\Private\Enums\Treasury\PropertyDataImportType;
use App\Private\Models\Treasury\PropertyDataImportResult;
use Tests\TestCase;

class PropertyDataImportTypeTest extends TestCase
{
    public function test_enum_values_and_labels(): void
    {
        $this->assertEquals('igac_r1', PropertyDataImportType::IGAC_R1->value);
        $this->assertEquals('igac_r2', PropertyDataImportType::IGAC_R2->value);
        $this->assertEquals('igac_res', PropertyDataImportType::IGAC_RES->value);

        $this->assertEquals([312, 297], PropertyDataImportType::IGAC_R1->lineWidths());
        $this->assertEquals([312, 297], PropertyDataImportType::IGAC_R2->lineWidths());
        $this->assertEquals([410], PropertyDataImportType::IGAC_RES->lineWidths());
    }

    public function test_readable_type_supports_legacy_migrated_values(): void
    {
        $result = new PropertyDataImportResult(['type' => 'igac_r2']);
        $this->assertEquals('IGAC Anual R2 (Estratos)', $result->readable_type);

        // Rows migrated from v0.1 by MigrateDFU carry raw legacy types.
        $legacy = new PropertyDataImportResult(['type' => 'r1']);
        $this->assertEquals('IGAC Anual R1', $legacy->readable_type);

        $unknown = new PropertyDataImportResult(['type' => 'mystery']);
        $this->assertEquals('mystery', $unknown->readable_type);
    }
}
```

- [ ] **Step 2: Run test, expect FAIL** (`Class ... PropertyDataImportType not found`)

Run: `./vendor/bin/sail artisan test --compact tests/Private/Unit/PropertyDataImportTypeTest.php`

- [ ] **Step 3: Create the enum**

`app/Private/Enums/Treasury/PropertyDataImportType.php`:

```php
<?php

namespace App\Private\Enums\Treasury;

enum PropertyDataImportType: string
{
    case IGAC_R1 = 'igac_r1';
    case IGAC_R2 = 'igac_r2';
    case IGAC_RES = 'igac_res';

    public function label(): string
    {
        return match ($this) {
            self::IGAC_R1 => 'IGAC Anual R1',
            self::IGAC_R2 => 'IGAC Anual R2 (Estratos)',
            self::IGAC_RES => 'IGAC Resolución',
        };
    }

    /**
     * Accepted fixed line widths for this file type.
     *
     * @return array<int>
     */
    public function lineWidths(): array
    {
        return match ($this) {
            self::IGAC_R1, self::IGAC_R2 => [312, 297],
            self::IGAC_RES => [410],
        };
    }
}
```

- [ ] **Step 4: Update the model**

In `PropertyDataImportResult`:
- Change `$fillable` to `['type', 'file', 'filename', 'ip']`.
- Replace `readableType()` with:

```php
public function readableType(): Attribute
{
    return new Attribute(
        get: fn () => PropertyDataImportType::tryFrom($this->type)?->label()
            ?? match ($this->type) {
                'r1' => PropertyDataImportType::IGAC_R1->label(),
                'r2' => PropertyDataImportType::IGAC_R2->label(),
                'res' => PropertyDataImportType::IGAC_RES->label(),
                default => $this->type,
            },
    );
}
```

with import `use App\Private\Enums\Treasury\PropertyDataImportType;`.

- [ ] **Step 5: Run test, expect PASS. Pint + commit**

```bash
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Enums/Treasury/PropertyDataImportType.php \
        app/Private/Models/Treasury/PropertyDataImportResult.php \
        tests/Private/Unit/PropertyDataImportTypeTest.php
git commit -m "feat(treasury): property data import type enum with legacy type support"
```

---

### Task 6: Fixed-width line parsers (R1, R2, RES)

Straight port of the v0.1 offsets (`PredialIgacUpdateJob::parse_line_r1/r2`, `UpdateIgacController::parse_line_*`) into pure, unit-testable classes.

**Files:**
- Create: `app/Private/Services/Treasury/PropertyDataImport/IgacR1Data.php`
- Create: `app/Private/Services/Treasury/PropertyDataImport/IgacR2Data.php`
- Create: `app/Private/Services/Treasury/PropertyDataImport/IgacResData.php`
- Create: `app/Private/Services/Treasury/PropertyDataImport/IgacLineParser.php`
- Test: `tests/Private/Unit/IgacLineParserTest.php`

- [ ] **Step 1: Write the failing tests**

`tests/Private/Unit/IgacLineParserTest.php`:

```php
<?php

namespace Tests\Private\Unit;

use App\Private\Services\Treasury\PropertyDataImport\IgacLineParser;
use Tests\TestCase;

class IgacLineParserTest extends TestCase
{
    /** Overwrite $value into $line at fixed-width [$start, $len], left-aligned space-padded. */
    private function field(string $line, int $start, int $len, string $value): string
    {
        return substr_replace($line, str_pad(substr($value, 0, $len), $len), $start, $len);
    }

    private function r1Line(): string
    {
        $line = str_repeat('0', 312);
        $line = $this->field($line, 5, 25, '0100000000010001000000000');
        $line = $this->field($line, 31, 3, '001');   // order
        $line = $this->field($line, 34, 3, '002');   // total
        $line = $this->field($line, 37, 100, 'PEREZ JUAN');
        $line = $this->field($line, 138, 1, 'C');    // document type
        $line = $this->field($line, 139, 12, '123456');
        $line = $this->field($line, 151, 100, 'CALLE 1 # 2-3');
        $line = $this->field($line, 252, 1, 'A');    // economic destination
        $line = $this->field($line, 253, 11, '00000000002'); // hectares
        $line = $this->field($line, 264, 4, '0500'); // square meters
        $line = $this->field($line, 268, 6, '000120'); // built area
        $line = $this->field($line, 274, 15, '000000010000000'); // appraisal
        $line = $this->field($line, 289, 8, '01012026'); // date dmY

        return $line;
    }

    public function test_parses_r1_line(): void
    {
        $data = (new IgacLineParser)->parseR1($this->r1Line());

        $this->assertEquals('0100000000010001000000000', $data->cadastral_code);
        $this->assertEquals('01', $data->property_type_code);
        $this->assertEquals(1, $data->owner_order);
        $this->assertEquals(2, $data->owner_total);
        $this->assertEquals('PEREZ JUAN', $data->owner_name);
        $this->assertEquals('C', $data->document_type);
        $this->assertEquals('123456', $data->document);
        $this->assertEquals('CALLE 1 # 2-3', $data->address);
        $this->assertEquals('A', $data->economic_destination_code);
        $this->assertEquals(2.0, $data->hectares);
        $this->assertEquals(500.0, $data->square_meters);
        $this->assertEquals(120.0, $data->built_area);
        $this->assertEquals(10000000.0, $data->appraisal_value);
        $this->assertEquals(2026, $data->date->year);
    }

    public function test_parses_r2_line(): void
    {
        $line = str_repeat('0', 312);
        $line = $this->field($line, 5, 25, '0100000000010001000000000');
        $line = $this->field($line, 34, 3, '001');
        $line = $this->field($line, 171, 1, '3');

        $data = (new IgacLineParser)->parseR2($line);

        $this->assertEquals('0100000000010001000000000', $data->cadastral_code);
        $this->assertEquals(3, $data->stratum);
    }

    public function test_parses_res_line_with_inscribe_payload(): void
    {
        $line = str_repeat('0', 410);
        $line = $this->field($line, 5, 13, 'RES-001');
        $line = $this->field($line, 36, 25, '0100000000010001000000000');
        $line = $this->field($line, 61, 1, 'I');
        $line = $this->field($line, 62, 1, '1');   // record type 1 carries full payload
        $line = $this->field($line, 63, 3, '001');
        $line = $this->field($line, 66, 3, '001');
        $line = $this->field($line, 69, 100, 'MARIA LOPEZ');
        $line = $this->field($line, 170, 1, 'C');
        $line = $this->field($line, 171, 12, '999888');
        $line = $this->field($line, 183, 100, 'CARRERA 9 # 8-7');
        $line = $this->field($line, 284, 1, 'B');
        $line = $this->field($line, 285, 11, '00000000000');
        $line = $this->field($line, 296, 4, '0250');
        $line = $this->field($line, 300, 6, '000080');
        $line = $this->field($line, 306, 15, '000000005000000');
        $line = $this->field($line, 321, 8, '15062026');

        $data = (new IgacLineParser)->parseRes($line);

        $this->assertTrue($data->inscribes);
        $this->assertFalse($data->cancels);
        $this->assertEquals('0100000000010001000000000', $data->cadastral_code);
        $this->assertNotNull($data->payload);
        $this->assertEquals('MARIA LOPEZ', $data->payload->owner_name);
        $this->assertEquals(5000000.0, $data->payload->appraisal_value);
    }

    public function test_parses_res_cancel_line_without_payload(): void
    {
        $line = str_repeat('0', 410);
        $line = $this->field($line, 36, 25, '0100000000010001000000000');
        $line = $this->field($line, 61, 1, 'C');
        $line = $this->field($line, 62, 1, '1');
        $line = $this->field($line, 321, 8, '15062026');

        $data = (new IgacLineParser)->parseRes($line);

        $this->assertTrue($data->cancels);
        $this->assertEquals(2026, $data->date->year);
    }
}
```

- [ ] **Step 2: Run tests, expect FAIL** (classes not found)

Run: `./vendor/bin/sail artisan test --compact tests/Private/Unit/IgacLineParserTest.php`

- [ ] **Step 3: Create the DTOs**

`app/Private/Services/Treasury/PropertyDataImport/IgacR1Data.php`:

```php
<?php

namespace App\Private\Services\Treasury\PropertyDataImport;

use Carbon\CarbonInterface;

final readonly class IgacR1Data
{
    public function __construct(
        public string $cadastral_code,
        public string $property_type_code,
        public int $owner_order,
        public int $owner_total,
        public string $owner_name,
        public string $document_type,
        public string $document,
        public string $address,
        public string $economic_destination_code,
        public float $hectares,
        public float $square_meters,
        public float $built_area,
        public float $appraisal_value,
        public CarbonInterface $date,
    ) {}
}
```

`app/Private/Services/Treasury/PropertyDataImport/IgacR2Data.php`:

```php
<?php

namespace App\Private\Services\Treasury\PropertyDataImport;

final readonly class IgacR2Data
{
    public function __construct(
        public string $cadastral_code,
        public int $owner_total,
        public int $stratum,
    ) {}
}
```

`app/Private/Services/Treasury/PropertyDataImport/IgacResData.php`:

```php
<?php

namespace App\Private\Services\Treasury\PropertyDataImport;

use Carbon\CarbonInterface;

final readonly class IgacResData
{
    public function __construct(
        public string $resolution_number,
        public string $filing_number,
        public string $procedure_type,
        public string $mutation_class,
        public string $cadastral_code,
        public string $property_type_code,
        public bool $cancels,
        public bool $inscribes,
        public int $record_type,
        public int $owner_order,
        public int $owner_total,
        public CarbonInterface $date,
        public ?IgacR1Data $payload,
    ) {}
}
```

- [ ] **Step 4: Create the parser**

`app/Private/Services/Treasury/PropertyDataImport/IgacLineParser.php` (offsets are a 1:1 port of v0.1 — do not "fix" them):

```php
<?php

namespace App\Private\Services\Treasury\PropertyDataImport;

use Illuminate\Support\Carbon;

/**
 * Parses fixed-width IGAC lines. Offsets ported verbatim from v0.1
 * (ams-main PredialIgacUpdateJob and UpdateIgacController).
 *
 * R1/R2 annual lines are 312 or 297 chars wide; RES lines are 410.
 * Callers are responsible for width validation and CP1252→UTF-8 conversion.
 */
class IgacLineParser
{
    public function parseR1(string $line): IgacR1Data
    {
        $cadastralCode = mb_substr($line, 5, 25);

        return new IgacR1Data(
            cadastral_code: $cadastralCode,
            property_type_code: mb_substr($cadastralCode, 0, 2),
            owner_order: (int) mb_substr($line, 31, 3),
            owner_total: (int) mb_substr($line, 34, 3),
            owner_name: rtrim(mb_substr($line, 37, 100)),
            document_type: mb_substr($line, 138, 1),
            document: rtrim(mb_substr($line, 139, 12)),
            address: rtrim(mb_substr($line, 151, 100)),
            economic_destination_code: mb_substr($line, 252, 1),
            hectares: (float) mb_substr($line, 253, 11),
            square_meters: (float) mb_substr($line, 264, 4),
            built_area: (float) mb_substr($line, 268, 6),
            appraisal_value: (float) mb_substr($line, 274, 15),
            date: Carbon::createFromFormat('dmY', mb_substr($line, 289, 8))->startOfDay(),
        );
    }

    public function parseR2(string $line): IgacR2Data
    {
        return new IgacR2Data(
            cadastral_code: mb_substr($line, 5, 25),
            owner_total: (int) mb_substr($line, 34, 3),
            stratum: (int) mb_substr($line, 171, 1),
        );
    }

    public function parseRes(string $line): IgacResData
    {
        $cadastralCode = mb_substr($line, 36, 25);
        $cancelaInscribe = mb_substr($line, 61, 1);
        $recordType = (int) mb_substr($line, 62, 1);

        $date = Carbon::hasFormat(mb_substr($line, 321, 8), 'dmY')
            ? Carbon::createFromFormat('dmY', mb_substr($line, 321, 8))->startOfDay()
            : Carbon::now()->startOfDay();

        $payload = null;

        if ($recordType === 1) {
            $payload = new IgacR1Data(
                cadastral_code: $cadastralCode,
                property_type_code: mb_substr($cadastralCode, 0, 2),
                owner_order: (int) mb_substr($line, 63, 3),
                owner_total: (int) mb_substr($line, 66, 3),
                owner_name: rtrim(mb_substr($line, 69, 100)),
                document_type: mb_substr($line, 170, 1),
                document: rtrim(mb_substr($line, 171, 12)),
                address: rtrim(mb_substr($line, 183, 100)),
                economic_destination_code: mb_substr($line, 284, 1),
                hectares: (float) mb_substr($line, 285, 11),
                square_meters: (float) mb_substr($line, 296, 4),
                built_area: (float) mb_substr($line, 300, 6),
                appraisal_value: (float) mb_substr($line, 306, 15),
                date: $date,
            );
        }

        return new IgacResData(
            resolution_number: rtrim(mb_substr($line, 5, 13)),
            filing_number: rtrim(mb_substr($line, 18, 15)),
            procedure_type: mb_substr($line, 33, 2),
            mutation_class: mb_substr($line, 35, 1),
            cadastral_code: $cadastralCode,
            property_type_code: mb_substr($cadastralCode, 0, 2),
            cancels: $cancelaInscribe === 'C',
            inscribes: $cancelaInscribe === 'I',
            record_type: $recordType,
            owner_order: (int) mb_substr($line, 63, 3),
            owner_total: (int) mb_substr($line, 66, 3),
            date: $date,
            payload: $payload,
        );
    }
}
```

> Upgrade over v0.1: for RES **inscribe** lines v0.1 threw away the file date and used `now()`; here the file date is used when parseable, falling back to `now()`.

- [ ] **Step 5: Run tests, expect PASS. Pint + commit**

```bash
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Services/Treasury/PropertyDataImport/ tests/Private/Unit/IgacLineParserTest.php
git commit -m "feat(treasury): fixed-width IGAC line parsers for R1, R2 and RES files"
```

---

### Task 7: IgacMutationApplier — apply parsed data to v0.2 models

**Files:**
- Create: `app/Private/Services/Treasury/PropertyDataImport/IgacMutationApplier.php`
- Test: `tests/Private/Feature/IgacMutationApplierTest.php`

- [ ] **Step 1: Write the failing tests**

```php
<?php

namespace Tests\Private\Feature;

use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyType;
use App\Private\Services\Treasury\PropertyDataImport\IgacLineParser;
use App\Private\Services\Treasury\PropertyDataImport\IgacMutationApplier;
use App\Private\Services\Treasury\PropertyDataImport\IgacR1Data;
use App\Private\Services\Treasury\PropertyDataImport\IgacR2Data;
use App\Private\Services\Treasury\PropertyDataImport\IgacResData;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class IgacMutationApplierTest extends TenantTestCase
{
    use RefreshDatabase;

    private function r1(array $overrides = []): IgacR1Data
    {
        return new IgacR1Data(...array_merge([
            'cadastral_code' => '0100000000010001000000000',
            'property_type_code' => '01',
            'owner_order' => 1,
            'owner_total' => 1,
            'owner_name' => 'JUAN PEREZ',
            'document_type' => 'C',
            'document' => '123456',
            'address' => 'CALLE 1 # 2-3',
            'economic_destination_code' => 'A',
            'hectares' => 0.0,
            'square_meters' => 500.0,
            'built_area' => 120.0,
            'appraisal_value' => 10000000.0,
            'date' => Carbon::parse('2026-01-01'),
        ], $overrides));
    }

    public function test_r1_creates_property_record_and_owner(): void
    {
        PropertyType::create(['name' => 'Urbano', 'code' => '01']);

        app(IgacMutationApplier::class)->applyR1($this->r1());

        $property = Property::where('cadastral_code', '0100000000010001000000000')->firstOrFail();

        $record = $property->records()->where('fiscal_year', 2026)->firstOrFail();
        $this->assertEquals('CALLE 1 # 2-3', $record->address);
        $this->assertEquals(10000000.0, (float) $record->appraisal_value);
        $this->assertEquals('A', $record->economic_destination_code);

        $owner = $property->owners()->where('fiscal_year', 2026)->firstOrFail();
        $this->assertEquals('JUAN PEREZ', $owner->name);
        $this->assertEquals('123456', $owner->identification_number);
        $this->assertTrue((bool) $owner->is_main); // order 1 → main owner
    }

    public function test_r1_is_idempotent_per_year_and_order(): void
    {
        PropertyType::create(['name' => 'Urbano', 'code' => '01']);
        $applier = app(IgacMutationApplier::class);

        $applier->applyR1($this->r1());
        $applier->applyR1($this->r1(['owner_name' => 'JUAN P PEREZ']));

        $property = Property::where('cadastral_code', '0100000000010001000000000')->firstOrFail();
        $this->assertEquals(1, $property->owners()->count());
        $this->assertEquals('JUAN P PEREZ', $property->owners()->first()->name);
        $this->assertEquals(1, $property->records()->count());
    }

    public function test_r2_updates_stratum_on_latest_record(): void
    {
        $property = PropertyFactory::new()
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'stratum' => null])
            ->create();

        app(IgacMutationApplier::class)->applyR2(new IgacR2Data(
            cadastral_code: $property->cadastral_code,
            owner_total: 1,
            stratum: 3,
        ));

        $this->assertEquals(3, $property->records()->first()->fresh()->stratum);
    }

    public function test_res_cancel_soft_deletes_record_and_owner_for_year(): void
    {
        $property = PropertyFactory::new()
            ->hasRecords(1, fn () => ['fiscal_year' => 2026])
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'identification_number' => '123456'])
            ->create();

        $res = new IgacResData(
            resolution_number: 'RES-1', filing_number: '', procedure_type: '01', mutation_class: '1',
            cadastral_code: $property->cadastral_code, property_type_code: '01',
            cancels: true, inscribes: false, record_type: 1,
            owner_order: 1, owner_total: 1,
            date: Carbon::parse('2026-06-15'),
            payload: $this->r1(['cadastral_code' => $property->cadastral_code, 'date' => Carbon::parse('2026-06-15')]),
        );

        app(IgacMutationApplier::class)->applyRes($res);

        $this->assertEquals(0, $property->records()->count());
        $this->assertEquals(1, $property->records()->withTrashed()->count());
        $this->assertEquals(0, $property->owners()->count());
    }

    public function test_res_inscribe_applies_payload_like_r1(): void
    {
        PropertyType::create(['name' => 'Urbano', 'code' => '01']);

        $res = new IgacResData(
            resolution_number: 'RES-2', filing_number: '', procedure_type: '02', mutation_class: '1',
            cadastral_code: '0100000000010001000000000', property_type_code: '01',
            cancels: false, inscribes: true, record_type: 1,
            owner_order: 1, owner_total: 1,
            date: Carbon::parse('2026-06-15'),
            payload: $this->r1(['date' => Carbon::parse('2026-06-15')]),
        );

        app(IgacMutationApplier::class)->applyRes($res);

        $this->assertNotNull(Property::where('cadastral_code', '0100000000010001000000000')->first());
    }
}
```

- [ ] **Step 2: Run tests, expect FAIL** (class not found)

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/IgacMutationApplierTest.php`

- [ ] **Step 3: Create the applier**

`app/Private/Services/Treasury/PropertyDataImport/IgacMutationApplier.php`:

```php
<?php

namespace App\Private\Services\Treasury\PropertyDataImport;

use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyType;

/**
 * Applies parsed IGAC data to v0.2 property models.
 *
 * Behavior ported from v0.1 (PredialIgacUpdateJob::handle_r1/handle_r2 and
 * UpdateIgacController::inscribe_predio/cancel_predio) with two upgrades:
 * cancels are soft deletes on the fiscal-year record/owner, and stratum
 * updates no longer depend on the buggy v0.1 predio_tipo check.
 */
class IgacMutationApplier
{
    public function applyR1(IgacR1Data $data): void
    {
        $property = Property::withTrashed()->firstWhere('cadastral_code', $data->cadastral_code);

        if ($property === null) {
            $property = new Property;
            $property->cadastral_code = $data->cadastral_code;
            $property->save();
        } elseif ($property->trashed()) {
            $property->restore();
        }

        $fiscalYear = $data->date->year;

        $owner = $property->owners()
            ->where('fiscal_year', $fiscalYear)
            ->where('order', $data->owner_order)
            ->first() ?? $property->owners()->make();

        $owner->forceFill([
            'fiscal_year' => $fiscalYear,
            'order' => $data->owner_order,
            'total' => $data->owner_total,
            'name' => $data->owner_name,
            'identification_type' => $data->document_type,
            'identification_number' => $data->document,
            'is_main' => $data->owner_order === 1,
        ])->save();

        if ($property->records()->where('fiscal_year', $fiscalYear)->doesntExist()) {
            $propertyType = PropertyType::firstWhere('code', $data->property_type_code)
                ?? PropertyType::where('code', '!=', '00')->orderBy('id')->first();

            $property->records()->make()->forceFill([
                'fiscal_year' => $fiscalYear,
                'address' => $data->address,
                'appraisal_value' => $data->appraisal_value,
                'hectares' => $data->hectares,
                'square_meters' => $data->square_meters,
                'built_area' => $data->built_area,
                'property_type_id' => $propertyType?->id,
                'economic_destination_code' => $data->economic_destination_code,
            ])->save();
        }
    }

    public function applyR2(IgacR2Data $data): void
    {
        $property = Property::firstWhere('cadastral_code', $data->cadastral_code);

        $record = $property?->records()->orderByDesc('fiscal_year')->first();

        $record?->forceFill(['stratum' => $data->stratum])->save();
    }

    public function applyRes(IgacResData $data): void
    {
        if ($data->cancels) {
            $this->cancel($data);

            return;
        }

        if ($data->inscribes && $data->payload !== null) {
            $this->applyR1($data->payload);
        }
    }

    protected function cancel(IgacResData $data): void
    {
        $property = Property::firstWhere('cadastral_code', $data->cadastral_code);

        if ($property === null) {
            return;
        }

        $property->records()
            ->where('fiscal_year', $data->date->year)
            ->get()
            ->each(fn ($record) => $record->delete());

        if ($data->payload?->document) {
            $property->owners()
                ->where('identification_number', $data->payload->document)
                ->get()
                ->each(fn ($owner) => $owner->delete());
        }
    }
}
```

- [ ] **Step 4: Run tests, expect PASS. Pint + commit**

```bash
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Services/Treasury/PropertyDataImport/IgacMutationApplier.php \
        tests/Private/Feature/IgacMutationApplierTest.php
git commit -m "feat(treasury): IGAC mutation applier for property data imports"
```

---

### Task 8: ProcessPropertyDataImport queued job

**Files:**
- Create: `app/Private/Jobs/Treasury/ProcessPropertyDataImport.php`
- Test: `tests/Private/Feature/ProcessPropertyDataImportTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\ProcessPropertyDataImport;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyDataImportResult;
use App\Private\Models\Treasury\PropertyType;
use App\Private\Services\Treasury\PropertyDataImport\IgacLineParser;
use App\Private\Services\Treasury\PropertyDataImport\IgacMutationApplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

class ProcessPropertyDataImportTest extends TenantTestCase
{
    use RefreshDatabase;

    private function field(string $line, int $start, int $len, string $value): string
    {
        return substr_replace($line, str_pad(substr($value, 0, $len), $len), $start, $len);
    }

    private function r1Line(string $cadastralCode): string
    {
        $line = str_repeat('0', 312);
        $line = $this->field($line, 5, 25, $cadastralCode);
        $line = $this->field($line, 31, 3, '001');
        $line = $this->field($line, 34, 3, '001');
        $line = $this->field($line, 37, 100, 'JUAN PEREZ');
        $line = $this->field($line, 138, 1, 'C');
        $line = $this->field($line, 139, 12, '123456');
        $line = $this->field($line, 151, 100, 'CALLE 1');
        $line = $this->field($line, 252, 1, 'A');
        $line = $this->field($line, 274, 15, '000000010000000');
        $line = $this->field($line, 289, 8, '01012026');

        return $line;
    }

    public function test_processes_r1_file_creating_details_and_properties(): void
    {
        Storage::fake('local');
        PropertyType::create(['name' => 'Urbano', 'code' => '01']);

        $content = $this->r1Line('0100000000010001000000000')."\n"
            .'TOO SHORT'."\n"
            .$this->r1Line('0100000000010002000000000')."\n";

        Storage::put('property-data-imports/test.txt', $content);

        $result = PropertyDataImportResult::create([
            'type' => 'igac_r1',
            'file' => 'property-data-imports/test.txt',
            'filename' => 'test.txt',
        ]);

        (new ProcessPropertyDataImport($result))->handle(new IgacLineParser, app(IgacMutationApplier::class));

        $result->refresh();

        $this->assertEquals('completed', $result->status);
        $this->assertNotNull($result->finished_at);
        $this->assertEquals(2, Property::count());
        $this->assertEquals(3, $result->details()->count());
        $this->assertEquals(1, $result->details()->whereNotNull('exception')->count());

        $detail = $result->details()->whereNull('exception')->first();
        $this->assertEquals('0100000000010001000000000', $detail->cadastral_code);
        $this->assertEquals('JUAN PEREZ', $detail->owner_name);
    }

    public function test_marks_failed_on_missing_file(): void
    {
        Storage::fake('local');

        $result = PropertyDataImportResult::create([
            'type' => 'igac_r1',
            'file' => 'property-data-imports/missing.txt',
            'filename' => 'missing.txt',
        ]);

        try {
            (new ProcessPropertyDataImport($result))->handle(new IgacLineParser, app(IgacMutationApplier::class));
            $this->fail('Expected exception for missing file');
        } catch (\Throwable $e) {
            (new ProcessPropertyDataImport($result))->failed($e);
        }

        $this->assertEquals('failed', $result->fresh()->status);
        $this->assertNotNull($result->fresh()->exception);
    }
}
```

- [ ] **Step 2: Run test, expect FAIL** (job class not found)

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/ProcessPropertyDataImportTest.php`

- [ ] **Step 3: Create the job**

`app/Private/Jobs/Treasury/ProcessPropertyDataImport.php`:

```php
<?php

namespace App\Private\Jobs\Treasury;

use App\Private\Enums\Treasury\PropertyDataImportType;
use App\Private\Models\Treasury\PropertyDataImportResult;
use App\Private\Services\Treasury\PropertyDataImport\IgacLineParser;
use App\Private\Services\Treasury\PropertyDataImport\IgacMutationApplier;
use App\Private\Services\Treasury\PropertyDataImport\IgacR1Data;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProcessPropertyDataImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 10800;

    public function __construct(public PropertyDataImportResult $importResult) {}

    public function handle(IgacLineParser $parser, IgacMutationApplier $applier): void
    {
        $result = $this->importResult;
        $type = PropertyDataImportType::from($result->type);

        $result->forceFill(['status' => 'processing'])->save();

        $path = Storage::path($result->file);

        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException("No se pudo abrir el archivo: {$result->file}");
        }

        $lineNumber = 0;

        while (($line = fgets($handle)) !== false) {
            $lineNumber++;
            // IGAC files arrive encoded in CP1252.
            $line = rtrim(mb_convert_encoding($line, 'UTF-8', 'Windows-1252'), "\n\r");

            if ($line === '') {
                continue;
            }

            if (! in_array(mb_strlen($line), $type->lineWidths())) {
                $result->details()->create([
                    'line' => $lineNumber,
                    'exception' => 'Longitud de línea inválida: '.mb_strlen($line)
                        .' (esperado: '.implode('/', $type->lineWidths()).')',
                ]);

                continue;
            }

            $this->processLine($type, $line, $lineNumber, $parser, $applier);
        }

        fclose($handle);

        $result->forceFill(['status' => 'completed', 'finished_at' => now()])->save();
    }

    protected function processLine(
        PropertyDataImportType $type,
        string $line,
        int $lineNumber,
        IgacLineParser $parser,
        IgacMutationApplier $applier,
    ): void {
        $detail = null;

        try {
            switch ($type) {
                case PropertyDataImportType::IGAC_R1:
                    $data = $parser->parseR1($line);
                    $detail = $this->importResult->details()->create(
                        $this->r1DetailAttributes($data, $lineNumber)
                    );
                    $applier->applyR1($data);
                    break;

                case PropertyDataImportType::IGAC_R2:
                    $data = $parser->parseR2($line);
                    $detail = $this->importResult->details()->create([
                        'line' => $lineNumber,
                        'cadastral_code' => $data->cadastral_code,
                        'owner_total' => $data->owner_total,
                        'stratum' => $data->stratum,
                    ]);
                    $applier->applyR2($data);
                    break;

                case PropertyDataImportType::IGAC_RES:
                    $data = $parser->parseRes($line);
                    $attributes = $data->payload !== null
                        ? $this->r1DetailAttributes($data->payload, $lineNumber)
                        : ['line' => $lineNumber, 'cadastral_code' => $data->cadastral_code, 'date' => $data->date];
                    $attributes['property_type'] = ($data->cancels ? 'C:' : 'I:').$data->resolution_number;
                    $detail = $this->importResult->details()->create($attributes);
                    $applier->applyRes($data);
                    break;
            }
        } catch (Throwable $e) {
            $detail ??= $this->importResult->details()->create(['line' => $lineNumber]);
            $detail->update(['exception' => $e->getMessage()]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function r1DetailAttributes(IgacR1Data $data, int $lineNumber): array
    {
        return [
            'line' => $lineNumber,
            'date' => $data->date,
            'cadastral_code' => $data->cadastral_code,
            'property_type' => $data->property_type_code,
            'owner_order' => $data->owner_order,
            'owner_total' => $data->owner_total,
            'owner_name' => $data->owner_name,
            'document_type' => $data->document_type,
            'document' => $data->document,
            'address' => $data->address,
            'economic_destination' => $data->economic_destination_code,
            'hectares' => $data->hectares,
            'square_meters' => $data->square_meters,
            'constructed_area' => $data->built_area,
            'appraisal_value' => $data->appraisal_value,
        ];
    }

    public function failed(?Throwable $exception): void
    {
        $this->importResult->forceFill([
            'status' => 'failed',
            'exception' => $exception?->getMessage(),
            'finished_at' => now(),
        ])->save();
    }
}
```

- [ ] **Step 4: Run tests, expect PASS. Pint + commit**

```bash
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Jobs/Treasury/ProcessPropertyDataImport.php tests/Private/Feature/ProcessPropertyDataImportTest.php
git commit -m "feat(treasury): queued property data import job with per-line audit"
```

---

### Task 9: PropertyDataImportResultController + routes

**Files:**
- Create: `app/Private/Http/Controllers/Treasury/PropertyDataImportResultController.php`
- Modify: `routes/private/web/treasury.php` (inside the `Route::name('treasury.')` group, after the `properties` routes)
- Test: `tests/Private/Feature/PropertyDataImportControllerTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\ProcessPropertyDataImport;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyDataImportResult;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

class PropertyDataImportControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = PrivateUserFactory::new()->create();
    }

    public function test_index_renders(): void
    {
        PropertyDataImportResult::create(['type' => 'igac_r1', 'file' => 'x', 'filename' => 'x.txt']);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_data_imports.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/property-data-imports/Index')
            ->has('imports.data', 1)
        );
    }

    public function test_store_uploads_file_and_dispatches_job(): void
    {
        Queue::fake();
        Storage::fake('local');

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_data_imports.store'), [
                'type' => 'igac_r1',
                'file' => UploadedFile::fake()->create('igac_r1_2026.txt', 10),
            ]);

        $result = PropertyDataImportResult::firstOrFail();
        $response->assertRedirect(route('private.treasury.property_data_imports.show', $result));

        $this->assertEquals('igac_r1', $result->type);
        $this->assertEquals('igac_r1_2026.txt', $result->filename);
        $this->assertEquals('pending', $result->status);
        Storage::assertExists($result->file);
        Queue::assertPushed(ProcessPropertyDataImport::class);
    }

    public function test_store_rejects_invalid_type(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_data_imports.store'), [
                'type' => 'bogus',
                'file' => UploadedFile::fake()->create('x.txt', 1),
            ]);

        $response->assertSessionHasErrors('type');
    }

    public function test_show_renders_with_details(): void
    {
        $result = PropertyDataImportResult::create(['type' => 'igac_r1', 'file' => 'x', 'filename' => 'x.txt']);
        $result->details()->create(['line' => 1, 'cadastral_code' => 'ABC']);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_data_imports.show', $result));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/property-data-imports/Show')
            ->has('details.data', 1)
        );
    }
}
```

- [ ] **Step 2: Run test, expect FAIL** (route not defined)

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/PropertyDataImportControllerTest.php`

- [ ] **Step 3: Create the controller**

`app/Private/Http/Controllers/Treasury/PropertyDataImportResultController.php`:

```php
<?php

namespace App\Private\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\PropertyDataImportType;
use App\Private\Jobs\Treasury\ProcessPropertyDataImport;
use App\Private\Models\Treasury\PropertyDataImportResult;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PropertyDataImportResultController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/property-data-imports';

    protected const ROUTE_PREFIX = 'private.treasury.property_data_imports';

    public function index(): Response
    {
        $imports = PropertyDataImportResult::query()
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'imports' => $imports,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'types' => collect(PropertyDataImportType::cases())
                ->map(fn (PropertyDataImportType $type) => [
                    'value' => $type->value,
                    'label' => $type->label(),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::enum(PropertyDataImportType::class)],
            'file' => ['required', 'file', 'max:51200'],
        ]);

        $filename = $validated['file']->getClientOriginalName();
        $file = $validated['file']->store('property-data-imports');

        $importResult = PropertyDataImportResult::create([
            'type' => $validated['type'],
            'file' => $file,
            'filename' => $filename,
            'ip' => $request->ip(),
        ]);

        ProcessPropertyDataImport::dispatch($importResult);

        return redirect()->route(static::ROUTE_PREFIX.'.show', $importResult);
    }

    public function show(PropertyDataImportResult $importResult): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'import' => $importResult,
            'details' => $importResult->details()
                ->orderBy('line')
                ->paginate(50)
                ->withQueryString(),
            'error_count' => $importResult->details()->whereNotNull('exception')->count(),
        ]);
    }

    public function file(PropertyDataImportResult $importResult): StreamedResponse
    {
        return Storage::download($importResult->file, $importResult->filename);
    }
}
```

- [ ] **Step 4: Register routes**

In `routes/private/web/treasury.php`, after the `properties` route block (around line 44), add:

```php
Route::resource('property_data_imports', Treasury\PropertyDataImportResultController::class)
    ->only(['index', 'create', 'store', 'show'])
    ->parameters(['property_data_imports' => 'import_result']);
Route::get('property_data_imports/{import_result}/file', [Treasury\PropertyDataImportResultController::class, 'file'])
    ->name('property_data_imports.file');
```

Note: the controller method signature parameter must be named `$importResult` and route parameter `import_result` — implicit binding matches on the camelCase of the route parameter.

- [ ] **Step 5: Run tests, expect PASS**

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/PropertyDataImportControllerTest.php`
Also run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/PrivateRoutingTest.php` (must stay green).

- [ ] **Step 6: Pint + commit**

```bash
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Http/Controllers/Treasury/PropertyDataImportResultController.php \
        routes/private/web/treasury.php tests/Private/Feature/PropertyDataImportControllerTest.php
git commit -m "feat(treasury): property data import controller and routes"
```

---

### Task 10: Import UI pages (Index / Create / Show)

**Files:**
- Create: `resources/js/private/pages/treasury/property-data-imports/Index.vue`
- Create: `resources/js/private/pages/treasury/property-data-imports/Create.vue`
- Create: `resources/js/private/pages/treasury/property-data-imports/Show.vue`
- Modify: `resources/js/private/components/navbars/Treasury.vue` (add nav link)

Model all three pages on `resources/js/private/pages/treasury/mass-invoice-generations/{Index,Create,Show}.vue` — same layout (`@/private/layouts/Default.vue`), same table/badge/pagination components, Wayfinder actions from `@/actions/App/Private/Http/Controllers/Treasury/PropertyDataImportResultController`.

- [ ] **Step 1: Regenerate Wayfinder types**

Run: `./vendor/bin/sail artisan wayfinder:generate`
Expected: `PropertyDataImportResultController.ts` appears under `resources/js/actions/App/Private/Http/Controllers/Treasury/`.

- [ ] **Step 2: Create Index.vue**

```vue
<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import Pagination from '@/private/components/Pagination.vue';
import { create, show } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyDataImportResultController';

interface ImportResult {
    id: number;
    type: string;
    readable_type: string;
    status: string;
    filename: string;
    finished_at: string | null;
    created_at: string;
}

defineProps<{
    imports: { data: ImportResult[]; links: unknown };
}>();

const statusClass = (status: string) =>
    ({
        pending: 'text-bg-secondary',
        processing: 'text-bg-info',
        completed: 'text-bg-success',
        failed: 'text-bg-danger',
    })[status] ?? 'text-bg-secondary';

const statusLabel = (status: string) =>
    ({
        pending: 'Pendiente',
        processing: 'Procesando',
        completed: 'Completado',
        failed: 'Fallido',
    })[status] ?? status;
</script>

<template>
    <Layout title="Importaciones de Datos Prediales (IGAC)">
        <template #actions>
            <Link :href="create().url" class="btn btn-primary">Nueva Importación</Link>
        </template>

        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Tipo</th>
                    <th>Archivo</th>
                    <th>Estado</th>
                    <th>Fecha</th>
                    <th>Finalizado</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="item in imports.data" :key="item.id">
                    <td>{{ item.readable_type }}</td>
                    <td>{{ item.filename }}</td>
                    <td><span class="badge" :class="statusClass(item.status)">{{ statusLabel(item.status) }}</span></td>
                    <td>{{ item.created_at }}</td>
                    <td>{{ item.finished_at ?? '—' }}</td>
                    <td class="text-end">
                        <Link :href="show(item.id).url" class="btn btn-sm btn-outline-primary">Ver</Link>
                    </td>
                </tr>
            </tbody>
        </table>

        <Pagination :links="imports.links" />
    </Layout>
</template>
```

Check `resources/js/private/pages/treasury/mass-invoice-generations/Index.vue` first: if it uses a different pagination component or table markup, mirror that instead — the structure above is the contract, not the exact markup.

- [ ] **Step 3: Create Create.vue**

```vue
<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyDataImportResultController';

defineProps<{
    types: { value: string; label: string }[];
}>();

const form = useForm({
    type: 'igac_r1',
    file: null as File | null,
});

function submit() {
    form.post(store().url);
}
</script>

<template>
    <Layout title="Nueva Importación de Datos Prediales">
        <template #actions>
            <ActionButtons enable-submit @submit="submit"></ActionButtons>
        </template>

        <form @submit.prevent="submit">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Tipo de archivo</label>
                    <select v-model="form.type" class="form-select" :class="{ 'is-invalid': form.errors.type }">
                        <option v-for="t in types" :key="t.value" :value="t.value">{{ t.label }}</option>
                    </select>
                    <div v-if="form.errors.type" class="invalid-feedback">{{ form.errors.type }}</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Archivo IGAC</label>
                    <input type="file" class="form-control" :class="{ 'is-invalid': form.errors.file }"
                        @input="form.file = ($event.target as HTMLInputElement).files?.[0] ?? null">
                    <div v-if="form.errors.file" class="invalid-feedback">{{ form.errors.file }}</div>
                    <div class="form-text">
                        R1/R2 anual: líneas de 312/297 caracteres. Resolución: líneas de 410 caracteres. Codificación Windows-1252.
                    </div>
                </div>
            </div>
        </form>
    </Layout>
</template>
```

- [ ] **Step 4: Create Show.vue** (with polling while pending/processing)

```vue
<script setup lang="ts">
import { router, usePoll } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import Pagination from '@/private/components/Pagination.vue';
import { file as downloadFile } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyDataImportResultController';

interface Detail {
    id: number;
    line: number | null;
    exception: string | null;
    cadastral_code: string | null;
    owner_name: string | null;
    document: string | null;
    address: string | null;
    appraisal_value: number | null;
    stratum: string | null;
}

const props = defineProps<{
    import: {
        id: number;
        readable_type: string;
        status: string;
        filename: string;
        exception: string | null;
        finished_at: string | null;
        created_at: string;
    };
    details: { data: Detail[]; links: unknown };
    error_count: number;
}>();

const { stop } = usePoll(4000, {}, {
    autoStart: props.import.status === 'pending' || props.import.status === 'processing',
});
</script>

<template>
    <Layout :title="`Importación #${props.import.id} — ${props.import.readable_type}`">
        <div class="row g-3 mb-4">
            <div class="col-md-3"><strong>Archivo:</strong>
                <a :href="downloadFile(props.import.id).url">{{ props.import.filename }}</a>
            </div>
            <div class="col-md-3"><strong>Estado:</strong> {{ props.import.status }}</div>
            <div class="col-md-3"><strong>Errores:</strong> {{ error_count }}</div>
            <div class="col-md-3"><strong>Finalizado:</strong> {{ props.import.finished_at ?? '—' }}</div>
        </div>

        <div v-if="props.import.exception" class="alert alert-danger">{{ props.import.exception }}</div>

        <table class="table table-sm table-hover align-middle">
            <thead>
                <tr>
                    <th>Línea</th>
                    <th>Código Catastral</th>
                    <th>Propietario</th>
                    <th>Documento</th>
                    <th>Dirección</th>
                    <th>Avalúo</th>
                    <th>Error</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="d in details.data" :key="d.id" :class="{ 'table-danger': d.exception }">
                    <td>{{ d.line }}</td>
                    <td>{{ d.cadastral_code ?? '—' }}</td>
                    <td>{{ d.owner_name ?? '—' }}</td>
                    <td>{{ d.document ?? '—' }}</td>
                    <td>{{ d.address ?? '—' }}</td>
                    <td>{{ d.appraisal_value ?? '—' }}</td>
                    <td>{{ d.exception ?? '' }}</td>
                </tr>
            </tbody>
        </table>

        <Pagination :links="details.links" />
    </Layout>
</template>
```

- [ ] **Step 5: Add nav link**

In `resources/js/private/components/navbars/Treasury.vue`, add a link to `private.treasury.property_data_imports.index` labeled **"Importaciones IGAC"** next to the existing Tesorería entries (match the file's existing `<Link>`/dropdown-item markup exactly).

- [ ] **Step 6: Build + verify**

Run: `./vendor/bin/sail npm run build`
Expected: build succeeds with no TS errors.
Then re-run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/PropertyDataImportControllerTest.php` (Inertia component assertions now resolve pages).

- [ ] **Step 7: Commit**

```bash
git add resources/js/private/pages/treasury/property-data-imports/ resources/js/private/components/navbars/Treasury.vue resources/js/actions resources/js/routes
git commit -m "feat(treasury): property data import UI pages and nav entry"
```

---

# Phase 3 — Legal notifications & bulk invoice PDFs

### Task 11: Bundle columns migration

**Files:**
- Create: `database/migrations/tenant/2026_07_05_000001_add_document_bundles_to_mass_invoice_generations.php`
- Modify: `app/Private/Models/Treasury/PropertyTax/MassInvoiceGeneration.php`

- [ ] **Step 1: Create the migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_mass_invoice_generations', function (Blueprint $table) {
            $table->string('bundle_state')->nullable();
            $table->string('pdf_bundle_path')->nullable();
            $table->string('zip_bundle_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_mass_invoice_generations', function (Blueprint $table) {
            $table->dropColumn(['bundle_state', 'pdf_bundle_path', 'zip_bundle_path']);
        });
    }
};
```

- [ ] **Step 2: Add the three column names to `MassInvoiceGeneration::$fillable`**

```php
'bundle_state',
'pdf_bundle_path',
'zip_bundle_path',
```

- [ ] **Step 3: Migrate tenants and run the existing suite section**

Run: `./vendor/bin/sail artisan tenants:migrate`
Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/MassGenerationJobsTest.php`
Expected: PASS (RefreshDatabase picks up the new migration automatically).

- [ ] **Step 4: Commit**

```bash
git add database/migrations/tenant/2026_07_05_000001_add_document_bundles_to_mass_invoice_generations.php \
        app/Private/Models/Treasury/PropertyTax/MassInvoiceGeneration.php
git commit -m "feat(treasury): bundle state and path columns on mass invoice generations"
```

---

### Task 12: Invoice PDF partial refactor + bundle view

The bundle needs many invoices in ONE dompdf document. `Invoice.blade.php` is a complete HTML document with `position: fixed` page headers — fixed elements repeat on *every* page of the whole document, which is wrong when invoices are concatenated. Solution: extract the invoice content into a partial that renders the header **in-flow** when bundling.

**Files:**
- Create: `resources/views/pdf/treasury/property-tax/partials/invoice-content.blade.php`
- Modify: `resources/views/pdf/treasury/property-tax/Invoice.blade.php`
- Create: `resources/views/pdf/treasury/property-tax/InvoiceBundle.blade.php`

- [ ] **Step 1: Extract the partial**

Cut everything inside `<body>...</body>` of `Invoice.blade.php` into `partials/invoice-content.blade.php` unchanged. The partial consumes the same variables (`$invoice`, `$property`, `$latest_record`, `$main_owner`).

- [ ] **Step 2: Rewrite Invoice.blade.php as a thin wrapper**

Keep the existing `<head>`/`<style>` block exactly as-is and replace the body with:

```blade
<body>
    @include('pdf.treasury.property-tax.partials.invoice-content', [
        'invoice' => $invoice,
        'property' => $property,
        'latest_record' => $latest_record,
        'main_owner' => $main_owner,
    ])
</body>
```

- [ ] **Step 3: Create InvoiceBundle.blade.php**

Copy the `<head>` of `Invoice.blade.php`, then **change the `#page-header` CSS rule from `position: fixed` to `position: static; top: auto;`** (in-flow header per invoice) and use this body:

```blade
<body>
    @foreach ($invoices as $entry)
        <div style="page-break-after: {{ $loop->last ? 'auto' : 'always' }};">
            @include('pdf.treasury.property-tax.partials.invoice-content', [
                'invoice' => $entry['invoice'],
                'property' => $entry['property'],
                'latest_record' => $entry['latest_record'],
                'main_owner' => $entry['main_owner'],
            ])
        </div>
    @endforeach
</body>
```

If `#page-header` in the extracted partial relies on the fixed-position offset (e.g. negative `top`), guard it in the bundle stylesheet with an override rather than editing the partial.

- [ ] **Step 4: Visual check**

Generate a single-invoice PDF through the existing route (`private.treasury.properties.invoices.download`) on the dev server and confirm it is unchanged. Run the existing suite:

Run: `./vendor/bin/sail artisan test --compact tests/Private/Unit/PropertyTaxDocumentGenerationTest.php`

- [ ] **Step 5: Commit**

```bash
git add resources/views/pdf/treasury/property-tax/
git commit -m "refactor(treasury): extract invoice PDF content partial and add bundle view"
```

---

### Task 13: GenerateMassInvoiceDocumentBundle job

**Files:**
- Create: `app/Private/Jobs/Treasury/GenerateMassInvoiceDocumentBundle.php`
- Test: `tests/Private/Feature/MassInvoiceDocumentBundleTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\GenerateMassInvoiceDocumentBundle;
use App\Private\Jobs\Treasury\GenerateMassInvoices;
use App\Private\Models\Treasury\PropertyTax\MassInvoiceGeneration;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class MassInvoiceDocumentBundleTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_generates_combined_pdf_and_zip_for_generation(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);
        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->count(2)
            ->create();

        $generation = MassInvoiceGeneration::create([]);
        (new GenerateMassInvoices($generation))->handle(app(PropertyTaxDocumentGenerationService::class));

        (new GenerateMassInvoiceDocumentBundle($generation->refresh()))->handle();

        $generation->refresh();

        $this->assertEquals('completed', $generation->bundle_state);
        $this->assertFileExists(storage_path('app/'.$generation->pdf_bundle_path));
        $this->assertFileExists(storage_path('app/'.$generation->zip_bundle_path));

        $zip = new \ZipArchive;
        $zip->open(storage_path('app/'.$generation->zip_bundle_path));
        $this->assertEquals(2, $zip->numFiles);
        $zip->close();
    }
}
```

- [ ] **Step 2: Run test, expect FAIL** (class not found)

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/MassInvoiceDocumentBundleTest.php`

- [ ] **Step 3: Create the job**

`app/Private/Jobs/Treasury/GenerateMassInvoiceDocumentBundle.php`:

```php
<?php

namespace App\Private\Jobs\Treasury;

use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\MassInvoiceGeneration;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Spatie\LaravelPdf\Facades\Pdf;
use Throwable;
use ZipArchive;

/**
 * Builds the legal-notification artifacts for a mass invoice generation:
 * one combined PDF (page-broken per invoice) and one ZIP of individual
 * invoice PDFs. Replaces v0.1 NotificacionesController::pdfResMasiva.
 *
 * An optional consecutive range limits the bundle (v0.1 "lote" behavior)
 * and bounds dompdf memory on very large generations.
 */
class GenerateMassInvoiceDocumentBundle implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 10800;

    public function __construct(
        public MassInvoiceGeneration $generation,
        public ?int $fromConsecutive = null,
        public ?int $toConsecutive = null,
    ) {}

    public function handle(): void
    {
        $this->generation->update(['bundle_state' => 'processing']);

        $invoices = Invoice::where('mass_invoice_generation_id', $this->generation->id)
            ->when($this->fromConsecutive, fn ($q) => $q->where('consecutive', '>=', $this->fromConsecutive))
            ->when($this->toConsecutive, fn ($q) => $q->where('consecutive', '<=', $this->toConsecutive))
            ->with('property', 'assessments.details')
            ->orderBy('consecutive')
            ->get();

        $directory = storage_path('app/private/mass-invoices');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $entries = $invoices->map(fn (Invoice $invoice) => [
            'invoice' => $invoice,
            'property' => $invoice->property,
            'latest_record' => $invoice->property?->records()->latest()->first(),
            'main_owner' => $invoice->property?->owners()->main()->latest()->first(),
        ]);

        // ── Combined PDF ────────────────────────────────────────────────
        $pdfRelative = 'private/mass-invoices/'.$this->generation->id.'-bundle.pdf';
        Pdf::view('pdf.treasury.property-tax.InvoiceBundle', ['invoices' => $entries])
            ->driver('dompdf')
            ->save(storage_path('app/'.$pdfRelative));

        // ── ZIP of individual PDFs ──────────────────────────────────────
        $zipRelative = 'private/mass-invoices/'.$this->generation->id.'-bundle.zip';
        $zip = new ZipArchive;
        $zip->open(storage_path('app/'.$zipRelative), ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($entries as $entry) {
            $tmp = tempnam(sys_get_temp_dir(), 'inv');

            Pdf::view('pdf.treasury.property-tax.Invoice', $entry)
                ->driver('dompdf')
                ->save($tmp);

            $zip->addFile($tmp, "factura-predial-{$entry['invoice']->consecutive}.pdf");
        }

        $zip->close();

        $this->generation->update([
            'bundle_state' => 'completed',
            'pdf_bundle_path' => $pdfRelative,
            'zip_bundle_path' => $zipRelative,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->generation->update(['bundle_state' => 'failed']);
    }
}
```

> `ZipArchive::addFile` reads source files at `close()`; the `tempnam` files exist until process end, which is safe here. If the ZIP comes out empty in practice, switch to `$zip->addFromString(...)` with `file_get_contents($tmp)`.

- [ ] **Step 4: Run test, expect PASS. Pint + commit**

```bash
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Jobs/Treasury/GenerateMassInvoiceDocumentBundle.php \
        tests/Private/Feature/MassInvoiceDocumentBundleTest.php
git commit -m "feat(treasury): mass invoice document bundle job (combined PDF + ZIP)"
```

---

### Task 14: Bundle controller actions, routes, and Show page controls

**Files:**
- Modify: `app/Private/Http/Controllers/Treasury/PropertyTax/MassInvoiceGenerationController.php`
- Modify: `routes/private/web/treasury.php`
- Modify: `resources/js/private/pages/treasury/mass-invoice-generations/Show.vue`
- Test: `tests/Private/Feature/PropertyDataImportControllerTest.php` sibling — extend `tests/Private/Feature/MassGenerationJobsTest.php`

- [ ] **Step 1: Write the failing test** (append to `MassGenerationJobsTest`)

```php
public function test_bundle_endpoint_dispatches_bundle_job(): void
{
    \Illuminate\Support\Facades\Queue::fake();
    $user = \Database\Factories\Private\Models\PrivateUserFactory::new()->create();

    $generation = MassInvoiceGeneration::create([]);

    $response = $this->actingAs($user, 'private')
        ->post(route('private.treasury.mass_invoice_generations.bundle', $generation), [
            'from_consecutive' => 1,
            'to_consecutive' => 100,
        ]);

    $response->assertRedirect();
    \Illuminate\Support\Facades\Queue::assertPushed(\App\Private\Jobs\Treasury\GenerateMassInvoiceDocumentBundle::class);
    $this->assertEquals('pending', $generation->fresh()->bundle_state);
}
```

- [ ] **Step 2: Run test, expect FAIL** (route not defined)

Run: `./vendor/bin/sail artisan test --compact --filter=test_bundle_endpoint_dispatches_bundle_job`

- [ ] **Step 3: Add controller methods**

In `MassInvoiceGenerationController`:

```php
public function bundle(Request $request, MassInvoiceGeneration $massInvoiceGeneration): RedirectResponse
{
    $validated = $request->validate([
        'from_consecutive' => 'nullable|integer|min:1',
        'to_consecutive' => 'nullable|integer|min:1|gte:from_consecutive',
    ]);

    $massInvoiceGeneration->update(['bundle_state' => 'pending']);

    GenerateMassInvoiceDocumentBundle::dispatch(
        $massInvoiceGeneration,
        $validated['from_consecutive'] ?? null,
        $validated['to_consecutive'] ?? null,
    );

    return back();
}

public function downloadBundle(MassInvoiceGeneration $massInvoiceGeneration, string $type): BinaryFileResponse
{
    $path = $type === 'zip'
        ? $massInvoiceGeneration->zip_bundle_path
        : $massInvoiceGeneration->pdf_bundle_path;

    abort_unless($path, 404);

    return response()->download(storage_path('app/'.$path));
}
```

Add import: `use App\Private\Jobs\Treasury\GenerateMassInvoiceDocumentBundle;`

- [ ] **Step 4: Add routes** (next to the existing mass_invoice_generations routes)

```php
Route::post('mass_invoice_generations/{mass_invoice_generation}/bundle', [PropertyTax\MassInvoiceGenerationController::class, 'bundle'])
    ->name('mass_invoice_generations.bundle');
Route::get('mass_invoice_generations/{mass_invoice_generation}/bundle/{type}', [PropertyTax\MassInvoiceGenerationController::class, 'downloadBundle'])
    ->whereIn('type', ['pdf', 'zip'])
    ->name('mass_invoice_generations.bundle.download');
```

- [ ] **Step 5: Run test, expect PASS**

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/MassGenerationJobsTest.php`

- [ ] **Step 6: Add Show.vue bundle card**

Run `./vendor/bin/sail artisan wayfinder:generate` first, then in `mass-invoice-generations/Show.vue` add (adapting to the page's existing card/section markup):

```vue
// <script setup> additions
import { useForm } from '@inertiajs/vue3';
import { bundle, downloadBundle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/MassInvoiceGenerationController';

const bundleForm = useForm({
    from_consecutive: null as number | null,
    to_consecutive: null as number | null,
});

function requestBundle() {
    bundleForm.post(bundle(props.generation.id).url);
}
```

```vue
<!-- template addition: notification documents card -->
<div class="card mt-4">
    <div class="card-header">Documentos de Notificación</div>
    <div class="card-body">
        <form class="row g-2 align-items-end" @submit.prevent="requestBundle">
            <div class="col-md-3">
                <label class="form-label">Desde consecutivo (opcional)</label>
                <input v-model.number="bundleForm.from_consecutive" type="number" class="form-control" min="1">
            </div>
            <div class="col-md-3">
                <label class="form-label">Hasta consecutivo (opcional)</label>
                <input v-model.number="bundleForm.to_consecutive" type="number" class="form-control" min="1">
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary"
                    :disabled="generation.bundle_state === 'pending' || generation.bundle_state === 'processing'">
                    Generar documentos
                </button>
            </div>
            <div class="col-md-3" v-if="generation.bundle_state === 'completed'">
                <a :href="downloadBundle([generation.id, 'pdf']).url" class="btn btn-outline-secondary me-2">PDF combinado</a>
                <a :href="downloadBundle([generation.id, 'zip']).url" class="btn btn-outline-secondary">ZIP</a>
            </div>
        </form>
        <div v-if="generation.bundle_state === 'processing' || generation.bundle_state === 'pending'" class="text-muted mt-2">
            Generando documentos…
        </div>
        <div v-if="generation.bundle_state === 'failed'" class="alert alert-danger mt-2">
            La generación de documentos falló.
        </div>
    </div>
</div>
```

Note: the `generation` prop must include the three new columns — they are on the model so the existing `'generation' => $massInvoiceGeneration` prop already serializes them.

- [ ] **Step 7: Build, Pint + commit**

```bash
./vendor/bin/sail npm run build
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Http/Controllers/Treasury/PropertyTax/MassInvoiceGenerationController.php \
        routes/private/web/treasury.php resources/js tests/Private/Feature/MassGenerationJobsTest.php
git commit -m "feat(treasury): bundle generation endpoint and download controls on mass invoice show page"
```

---

### Task 15: Notifications browsing page

Replaces v0.1 `NotificacionesController` index/search over `facturas_masivas`.

**Files:**
- Create: `app/Private/Http/Controllers/Treasury/PropertyTax/NotificationController.php`
- Modify: `routes/private/web/treasury.php`
- Create: `resources/js/private/pages/treasury/notifications/Index.vue`
- Modify: `resources/js/private/components/navbars/Treasury.vue`
- Test: `tests/Private/Feature/NotificationControllerTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\MassInvoiceGeneration;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class NotificationControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = PrivateUserFactory::new()->create();
    }

    private function makeMassInvoice(string $ownerName, int $consecutive): Invoice
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => $ownerName])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026])
            ->create();

        $generation = MassInvoiceGeneration::firstOrCreate([]);

        return Invoice::create([
            'property_id' => $property->id,
            'mass_invoice_generation_id' => $generation->id,
            'consecutive' => $consecutive,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);
    }

    public function test_index_lists_only_mass_generated_invoices(): void
    {
        $this->makeMassInvoice('JUAN PEREZ', 1);

        // A manually generated invoice must NOT appear.
        $property = PropertyFactory::new()->create();
        Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 99,
            'amount' => 500,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.notifications.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/notifications/Index')
            ->has('invoices.data', 1)
        );
    }

    public function test_search_filters_by_owner_name(): void
    {
        $this->makeMassInvoice('JUAN PEREZ', 1);
        $this->makeMassInvoice('ANA GOMEZ', 2);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.notifications.index', ['search' => 'GOMEZ']));

        $response->assertInertia(fn ($page) => $page->has('invoices.data', 1));
    }
}
```

- [ ] **Step 2: Run test, expect FAIL** (route not defined)

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/NotificationControllerTest.php`

- [ ] **Step 3: Create the controller**

`app/Private/Http/Controllers/Treasury/PropertyTax/NotificationController.php`:

```php
<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Legal-notification browsing over mass-generated invoices.
 * Replaces the v0.1 "Notificaciones Jurídicas" page that read facturas_masivas.
 */
class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->toString();

        $invoices = Invoice::query()
            ->whereNotNull('mass_invoice_generation_id')
            ->with(['property.owners', 'massGeneration'])
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('consecutive', 'like', "%{$search}%")
                ->orWhereHas('property', fn ($p) => $p
                    ->where('cadastral_code', 'like', "%{$search}%")
                    ->orWhereHas('owners', fn ($o) => $o
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('identification_number', 'like', "%{$search}%")))))
            ->orderByDesc('consecutive')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('treasury/notifications/Index', [
            'invoices' => $invoices,
            'search' => $search,
        ]);
    }
}
```

- [ ] **Step 4: Add the route** (inside the `treasury.` group)

```php
Route::get('notifications', [PropertyTax\NotificationController::class, 'index'])
    ->name('notifications.index');
```

- [ ] **Step 5: Run test, expect PASS**

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/NotificationControllerTest.php`

- [ ] **Step 6: Create the page**

Run `./vendor/bin/sail artisan wayfinder:generate`, then `resources/js/private/pages/treasury/notifications/Index.vue`:

```vue
<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import Pagination from '@/private/components/Pagination.vue';
import { index } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/NotificationController';
import { download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/InvoiceController';
import { show as showProperty } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';

interface NotificationInvoice {
    id: string;
    consecutive: number;
    amount: number;
    years: number[];
    created_at: string;
    property: {
        id: string;
        cadastral_code: string;
        latest_main_owner: { name: string; identification_number: string } | null;
        latest_record: { address: string } | null;
    } | null;
}

const props = defineProps<{
    invoices: { data: NotificationInvoice[]; links: unknown };
    search: string;
}>();

const search = ref(props.search);

function submitSearch() {
    router.get(index().url, { search: search.value }, { preserveState: true, replace: true });
}
</script>

<template>
    <Layout title="Notificaciones — Facturación Masiva">
        <form class="mb-3" @submit.prevent="submitSearch">
            <div class="input-group" style="max-width: 480px">
                <input v-model="search" type="search" class="form-control"
                    placeholder="Consecutivo, propietario, documento o código catastral">
                <button class="btn btn-outline-primary" type="submit">Buscar</button>
            </div>
        </form>

        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Resolución</th>
                    <th>Código Catastral</th>
                    <th>Propietario</th>
                    <th>Documento</th>
                    <th>Dirección</th>
                    <th>Vigencias</th>
                    <th>Total</th>
                    <th>Fecha</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="invoice in invoices.data" :key="invoice.id">
                    <td>{{ invoice.consecutive }}</td>
                    <td>{{ invoice.property?.cadastral_code }}</td>
                    <td>{{ invoice.property?.latest_main_owner?.name ?? '—' }}</td>
                    <td>{{ invoice.property?.latest_main_owner?.identification_number ?? '—' }}</td>
                    <td>{{ invoice.property?.latest_record?.address ?? '—' }}</td>
                    <td>{{ invoice.years.join(', ') }}</td>
                    <td>{{ invoice.amount }}</td>
                    <td>{{ invoice.created_at }}</td>
                    <td class="text-end">
                        <a v-if="invoice.property" class="btn btn-sm btn-outline-secondary"
                            :href="download([invoice.property.id, invoice.id]).url">PDF</a>
                    </td>
                </tr>
            </tbody>
        </table>

        <Pagination :links="invoices.links" />
    </Layout>
</template>
```

- [ ] **Step 7: Add nav link** — in `navbars/Treasury.vue`, add **"Notificaciones"** pointing to `private.treasury.notifications.index` following the file's existing entry pattern.

- [ ] **Step 8: Build, Pint + commit**

```bash
./vendor/bin/sail npm run build
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Http/Controllers/Treasury/PropertyTax/NotificationController.php \
        routes/private/web/treasury.php resources/js tests/Private/Feature/NotificationControllerTest.php
git commit -m "feat(treasury): legal notifications page over mass-generated invoices"
```

---

# Phase 4 — Persuasive collection notices (facturas_persuasivas)

v0.2 re-implementation of v0.1 `FacturaPersuasivaController` (ams-main, added March 2026). v0.1 behavior: staff searches a property, selects fiscal years from the liquidation, sets a (backdatable) notice date; the system stores a full JSON snapshot with its own consecutive and renders a letter-style PDF plus an **editable Word export** (staff customize the letter before sending). v0.2 upgrades: English domain model `PersuasiveNotice`, persisted `Assessment` rows via the `property_tax_assessments_documents` morph pivot instead of a JSON blob, generation through `PropertyTaxDocumentGenerationService`, Spatie PDF with the standard v0.2 layout.

### Task 16: PersuasiveNotice migration + model

**Files:**
- Create: `database/migrations/tenant/2026_07_05_000002_create_property_tax_persuasive_notices_table.php`
- Create: `app/Private/Models/Treasury/PropertyTax/PersuasiveNotice.php`

- [ ] **Step 1: Create the migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_tax_persuasive_notices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedInteger('consecutive');
            $table->decimal('amount', 29, 2);
            $table->decimal('administrative_charge', 29, 2)->nullable();
            $table->json('years');
            $table->date('notice_date');
            $table->string('ip')->nullable();
            $table->char('property_id', 26);
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->cascadeOnUpdate()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_tax_persuasive_notices');
    }
};
```

- [ ] **Step 2: Create the model** (mirrors `Invoice`)

`app/Private/Models/Treasury/PropertyTax/PersuasiveNotice.php`:

```php
<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\Property;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Persuasive Collection Notice
 *
 * Formal pre-coercive collection letter (cobro persuasivo) generated for a
 * delinquent property. Replaces v0.1 facturas_persuasivas.
 *
 * @property string $id
 * @property int $consecutive Own consecutive sequence, independent from invoices
 * @property float $amount
 * @property float|null $administrative_charge
 * @property array<int> $years Fiscal years included in the notice
 * @property CarbonInterface $notice_date Official (possibly backdated) notice date
 * @property string|null $ip
 * @property Collection $assessments
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PersuasiveNotice extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $table = 'property_tax_persuasive_notices';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'years' => 'array',
            'notice_date' => 'date',
            'administrative_charge' => 'decimal:2',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function assessments(): MorphToMany
    {
        return $this->morphToMany(
            Assessment::class,
            'document',
            'property_tax_assessments_documents',
        );
    }
}
```

- [ ] **Step 3: Migrate + verify**

Run: `./vendor/bin/sail artisan tenants:migrate`
Run: `./vendor/bin/sail artisan test --compact tests/Private/Unit/PropertyTaxDocumentGenerationTest.php`
Expected: PASS (no behavior change yet).

- [ ] **Step 4: Commit**

```bash
git add database/migrations/tenant/2026_07_05_000002_create_property_tax_persuasive_notices_table.php \
        app/Private/Models/Treasury/PropertyTax/PersuasiveNotice.php
git commit -m "feat(treasury): persuasive notice model and tenant schema"
```

---

### Task 17: Persuasive notice generation in the document service

**Files:**
- Modify: `app/Private/Services/Treasury/PropertyTaxDocumentGenerationService.php`
- Test: `tests/Private/Unit/PropertyTaxDocumentGenerationTest.php`

- [ ] **Step 1: Write the failing test** (append; reuses the file's fixture style)

```php
public function test_can_generate_persuasive_notice_with_year_selection_and_own_consecutive(): void
{
    $property = PropertyFactory::new()
        ->hasOwners(1, fn () => ['fiscal_year' => 2025])
        ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'appraisal_value' => 10000])
        ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
        ->create();

    $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2025]);

    RateSetting::create([
        'type' => 'property', 'value' => 10, 'divisor' => 1000,
        'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
        'statute_id' => $statute->id,
    ]);

    $service = app(PropertyTaxDocumentGenerationService::class);

    $notice = $service->generateAndPersistPersuasiveNoticeForProperty(
        property: $property,
        filter_years: [2026],
        notice_date: Carbon::parse('2026-01-15'),
        now: Carbon::parse('2026-02-01'),
    );

    $this->assertEquals(1, $notice->consecutive);
    $this->assertEquals([2026], $notice->years);
    $this->assertEquals(100, $notice->amount);
    $this->assertEquals('2026-01-15', $notice->notice_date->toDateString());
    $this->assertCount(1, $notice->assessments);

    $second = $service->generateAndPersistPersuasiveNoticeForProperty(
        property: $property,
        now: Carbon::parse('2026-02-01'),
    );

    $this->assertEquals(2, $second->consecutive);
    // notice_date defaults to the calculation reference date when omitted.
    $this->assertEquals('2026-02-01', $second->notice_date->toDateString());
}
```

Add import: `use App\Private\Models\Treasury\PropertyTax\PersuasiveNotice;`

- [ ] **Step 2: Run test, expect FAIL** (unknown method)

Run: `./vendor/bin/sail artisan test --compact --filter=test_can_generate_persuasive_notice_with_year_selection_and_own_consecutive`

- [ ] **Step 3: Implement the service method**

Add to `PropertyTaxDocumentGenerationService` (import `PersuasiveNotice`); mirrors `generateInvoiceForProperty`:

```php
public function generateAndPersistPersuasiveNoticeForProperty(
    Property $property,
    ?array $filter_years = null,
    ?CarbonInterface $notice_date = null,
    ?float $minimum_debt = null,
    ?float $maximum_debt = null,
    ?CarbonInterface $now = null,
): PersuasiveNotice {
    $now ??= Carbon::now();

    $calculation_result = $this->calculateAssessments(property: $property, now: $now);

    $assessments = $filter_years !== null
        ? array_values(array_filter(
            $calculation_result['assessments'],
            fn (Assessment $a) => in_array($a->fiscal_year, $filter_years),
        ))
        : $calculation_result['assessments'];

    $adminCharge = $this->resolveAdministrativeCharge($assessments);

    $amount = array_reduce(
        $assessments,
        fn (float $carry, Assessment $assessment) => $carry + $assessment->total,
        0.0,
    );

    $this->assertDebtWithinRange($amount + $adminCharge, $minimum_debt, $maximum_debt);

    $notice = DB::transaction(fn () => PersuasiveNotice::create([
        'property_id' => $property->id,
        'consecutive' => PersuasiveNotice::max('consecutive') + 1,
        'amount' => $amount + $adminCharge,
        'administrative_charge' => $adminCharge ?: null,
        'years' => array_map(fn (Assessment $a) => $a->fiscal_year, $assessments),
        'notice_date' => $notice_date ?? $now,
        'ip' => request()?->ip(),
    ]));

    $notice->assessments()->attach($assessments);

    return $notice;
}
```

- [ ] **Step 4: Run tests, expect PASS. Pint + commit**

```bash
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Services/Treasury/PropertyTaxDocumentGenerationService.php \
        tests/Private/Unit/PropertyTaxDocumentGenerationTest.php
git commit -m "feat(treasury): persuasive notice generation in document service"
```

---

### Task 18: PersuasiveNoticeController + routes

**Files:**
- Create: `app/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveNoticeController.php`
- Modify: `routes/private/web/treasury.php`
- Test: `tests/Private/Feature/PersuasiveNoticeControllerTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\PersuasiveNotice;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Carbon\Carbon;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PersuasiveNoticeControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-01'));
        $this->user = PrivateUserFactory::new()->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);
        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
    }

    private function makeProperty()
    {
        return PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();
    }

    public function test_store_creates_notice_with_selected_years(): void
    {
        $property = $this->makeProperty();

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.persuasive_notices.store', $property), [
                'years' => [2026],
                'notice_date' => '2026-01-15',
            ]);

        $notice = PersuasiveNotice::firstOrFail();
        $response->assertRedirect(route('private.treasury.properties.persuasive_notices.show', [$property, $notice]));
        $this->assertEquals([2026], $notice->years);
        $this->assertEquals('2026-01-15', $notice->notice_date->toDateString());
    }

    public function test_store_requires_years_and_notice_date(): void
    {
        $property = $this->makeProperty();

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.persuasive_notices.store', $property), []);

        $response->assertSessionHasErrors(['years', 'notice_date']);
    }

    public function test_global_index_renders(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.persuasive_notices.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('treasury/persuasive-notices/Index'));
    }

    public function test_word_export_returns_msword_response(): void
    {
        $property = $this->makeProperty();

        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.persuasive_notices.store', $property), [
                'years' => [2026],
                'notice_date' => '2026-01-15',
            ]);

        $notice = PersuasiveNotice::firstOrFail();

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.persuasive_notices.word', [$property, $notice]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/msword');
    }

    public function test_destroy_force_deletes(): void
    {
        $property = $this->makeProperty();

        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.persuasive_notices.store', $property), [
                'years' => [2026],
                'notice_date' => '2026-01-15',
            ]);

        $notice = PersuasiveNotice::firstOrFail();

        $this->actingAs($this->user, 'private')
            ->delete(route('private.treasury.properties.persuasive_notices.destroy', [$property, $notice]));

        $this->assertDatabaseMissing('property_tax_persuasive_notices', ['id' => $notice->id]);
    }
}
```

- [ ] **Step 2: Run test, expect FAIL** (routes not defined)

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/PersuasiveNoticeControllerTest.php`

- [ ] **Step 3: Create the controller**

`app/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveNoticeController.php`:

```php
<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\PersuasiveNotice;
use App\Private\Services\Treasury\PropertyTaxCalculationService;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;

class PersuasiveNoticeController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/properties/persuasive-notices';

    protected const ROUTE_PREFIX = 'private.treasury.properties.persuasive_notices';

    public function __construct(
        protected PropertyTaxCalculationService $taxService,
        protected PropertyTaxDocumentGenerationService $documentService,
    ) {}

    public function index(?Property $property = null): Response
    {
        if ($property) {
            $notices = $property->persuasiveNotices()
                ->withTrashed()
                ->orderByDesc('consecutive')
                ->paginate(15)
                ->withQueryString();

            return Inertia::render(static::INERTIA_PREFIX.'/Index', [
                'property' => $property,
                'notices' => $notices,
            ]);
        }

        $notices = PersuasiveNotice::query()
            ->with('property')
            ->withTrashed()
            ->orderByDesc('consecutive')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('treasury/persuasive-notices/Index', [
            'notices' => $notices,
        ]);
    }

    public function create(Property $property): Response|RedirectResponse
    {
        try {
            // Non-persisting preview so staff can pick fiscal years.
            $assessments = collect($this->taxService->calculate($property));
        } catch (PropertyTaxCalculationException $e) {
            return back()->withErrors(['error' => 'No se pudo calcular la liquidación. ('.$e->getMessage().')']);
        }

        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'property' => $property,
            'assessments' => $assessments->map(fn ($assessment) => [
                'fiscal_year' => $assessment->fiscal_year,
                'total_value' => $assessment->total_value,
                'total_interest' => $assessment->total_interest,
                'total' => $assessment->total,
            ])->values(),
        ]);
    }

    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'years' => 'required|array|min:1',
            'years.*' => 'integer|min:2000|max:2100',
            'notice_date' => 'required|date',
        ]);

        try {
            $notice = $this->documentService->generateAndPersistPersuasiveNoticeForProperty(
                property: $property,
                filter_years: array_map('intval', $validated['years']),
                notice_date: \Illuminate\Support\Carbon::parse($validated['notice_date']),
            );
        } catch (PropertyTaxCalculationException $e) {
            return back()->withErrors(['error' => 'No se pudo generar la factura persuasiva. ('.$e->getMessage().')']);
        }

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $notice]);
    }

    public function show(Property $property, PersuasiveNotice $persuasiveNotice): Response
    {
        $persuasiveNotice->load('assessments.details');

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'notice' => $persuasiveNotice,
        ]);
    }

    public function download(Property $property, PersuasiveNotice $persuasiveNotice, Request $request): HttpResponse
    {
        return Pdf::view('pdf.treasury.property-tax.PersuasiveNotice', $this->viewData($property, $persuasiveNotice))
            ->driver('dompdf')
            ->name("factura-persuasiva-{$persuasiveNotice->consecutive}.pdf")
            ->toResponse($request);
    }

    public function word(Property $property, PersuasiveNotice $persuasiveNotice): HttpResponse
    {
        $html = view(
            'pdf.treasury.property-tax.PersuasiveNotice',
            $this->viewData($property, $persuasiveNotice) + ['is_word' => true],
        )->render();

        return response($html)
            ->header('Content-Type', 'application/msword')
            ->header(
                'Content-Disposition',
                'attachment; filename="factura-persuasiva-'.$persuasiveNotice->consecutive.'.doc"',
            );
    }

    public function trashedToggle(Property $property, PersuasiveNotice $persuasiveNotice): RedirectResponse
    {
        if ($persuasiveNotice->trashed()) {
            $persuasiveNotice->restore();
        } else {
            $persuasiveNotice->delete();
        }

        return back();
    }

    public function destroy(Property $property, PersuasiveNotice $persuasiveNotice): RedirectResponse
    {
        $persuasiveNotice->forceDelete();

        return redirect()->route(static::ROUTE_PREFIX.'.index', $property);
    }

    /**
     * @return array{notice: PersuasiveNotice, property: Property, latest_record: mixed, main_owner: mixed}
     */
    protected function viewData(Property $property, PersuasiveNotice $persuasiveNotice): array
    {
        $persuasiveNotice->load('assessments.details');

        return [
            'notice' => $persuasiveNotice,
            'property' => $property,
            'latest_record' => $property->records()->latest()->first(),
            'main_owner' => $property->owners()->main()->latest()->first(),
        ];
    }
}
```

- [ ] **Step 4: Add the `persuasiveNotices` relation to `Property`**

In `app/Private/Models/Treasury/Property.php` (next to `invoices()`):

```php
public function persuasiveNotices(): HasMany
{
    return $this->hasMany(PropertyTax\PersuasiveNotice::class);
}
```

(Use the FQCN import style already present in that file: add `use App\Private\Models\Treasury\PropertyTax\PersuasiveNotice;` and reference `PersuasiveNotice::class`.)

- [ ] **Step 5: Register routes** (in `routes/private/web/treasury.php`, after the `properties.invoices` block)

```php
Route::resource('persuasive_notices', PropertyTax\PersuasiveNoticeController::class)
    ->withTrashed()
    ->only(['index']);

Route::resource('properties.persuasive_notices', PropertyTax\PersuasiveNoticeController::class)
    ->withTrashed()
    ->only(['index', 'create', 'store', 'show', 'destroy'])
    ->parameters(['persuasive_notices' => 'persuasive_notice']);
Route::patch('properties/{property}/persuasive_notices/{persuasive_notice}/trashed_toggle', [PropertyTax\PersuasiveNoticeController::class, 'trashedToggle'])
    ->withTrashed()
    ->name('properties.persuasive_notices.trashed_toggle');
Route::get('properties/{property}/persuasive_notices/{persuasive_notice}/download', [PropertyTax\PersuasiveNoticeController::class, 'download'])
    ->withTrashed()
    ->name('properties.persuasive_notices.download');
Route::get('properties/{property}/persuasive_notices/{persuasive_notice}/word', [PropertyTax\PersuasiveNoticeController::class, 'word'])
    ->withTrashed()
    ->name('properties.persuasive_notices.word');
```

- [ ] **Step 6: Run tests**

The Inertia component assertions need the Vue pages to exist only at build time, but `assertInertia` checks the component string server-side — the store/word/destroy tests pass now; the index test asserts the component name only. If `test_global_index_renders` fails on page resolution, finish Task 20 first, then re-run.

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/PersuasiveNoticeControllerTest.php`
Also: `./vendor/bin/sail artisan test --compact tests/Private/Feature/PrivateRoutingTest.php`

- [ ] **Step 7: Pint + commit**

```bash
./vendor/bin/sail php vendor/bin/pint --dirty --format agent
git add app/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveNoticeController.php \
        app/Private/Models/Treasury/Property.php routes/private/web/treasury.php \
        tests/Private/Feature/PersuasiveNoticeControllerTest.php
git commit -m "feat(treasury): persuasive notice controller, property relation and routes"
```

---

### Task 19: Persuasive notice PDF letter view (PDF + Word)

**Files:**
- Create: `resources/views/pdf/treasury/property-tax/PersuasiveNotice.blade.php`

- [ ] **Step 1: Create the view**

Copy the `<head>`/`<style>` skeleton from `Invoice.blade.php` (page setup, `#page-header`, table styles) and use this body structure. When `$is_word ?? false` is true, the fixed page-header must render in-flow (dompdf-only CSS confuses Word), so guard the `position: fixed` rule with `@unless($is_word ?? false)`:

```blade
<body>
    <div id="page-header" class="clearfix">
        <div class="title">
            Factura Persuasiva #{{ $notice->consecutive }}<br>
            {{ $property->cadastral_code }}
        </div>
        <div class="header-right">
            Fecha de la factura: {{ $notice->notice_date?->format('d/m/Y') }}<br>
            Generada el {{ $notice->created_at?->format('d/m/Y H:i') }}
        </div>
    </div>

    <h2>COBRO PERSUASIVO — IMPUESTO PREDIAL UNIFICADO</h2>

    <p>
        Señor(a) contribuyente
        <strong>{{ $main_owner?->name ?? '—' }}</strong>
        ({{ $main_owner ? ($main_owner->identification_type.' '.$main_owner->identification_number) : '—' }}),
        propietario(a) y/o poseedor(a) del predio identificado con código catastral
        <strong>{{ $property->cadastral_code }}</strong>
        @if ($property->registration_number)
            y matrícula inmobiliaria <strong>{{ $property->registration_number }}</strong>
        @endif
        ubicado en <strong>{{ $latest_record?->address ?? '—' }}</strong>:
    </p>

    <p>
        En ejercicio de la gestión de cobro persuasivo prevista en la Ley 1066 de 2006 y en el
        Estatuto Tributario, de manera atenta lo(a) invitamos a ponerse al día con las
        obligaciones del Impuesto Predial Unificado correspondientes a las vigencias
        <strong>{{ implode(', ', $notice->years ?? []) }}</strong>, cuyo detalle se relaciona
        a continuación:
    </p>

    <table class="detail-table">
        <thead>
            <tr>
                <th>Vigencia</th>
                <th>Concepto</th>
                <th>Valor</th>
                <th>Intereses</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($notice->assessments->sortBy('fiscal_year') as $assessment)
                @foreach ($assessment->details as $detail)
                    <tr>
                        <td>{{ $assessment->fiscal_year }}</td>
                        <td>{{ ['property' => 'Predial', 'fire_department' => 'Bomberos', 'environmental' => 'Ambiental', 'street_lighting' => 'Alumbrado público'][$detail->type] ?? $detail->type }}</td>
                        <td>${{ number_format($detail->value, 0, ',', '.') }}</td>
                        <td>${{ number_format($detail->interest ?? 0, 0, ',', '.') }}</td>
                        <td>${{ number_format($detail->total, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th colspan="4">TOTAL A PAGAR</th>
                <th>${{ number_format($notice->amount, 0, ',', '.') }}</th>
            </tr>
        </tfoot>
    </table>

    @if ($notice->administrative_charge)
        <p>Incluye gastos administrativos por ${{ number_format($notice->administrative_charge, 0, ',', '.') }}.</p>
    @endif

    <p>
        El no pago oportuno de estas obligaciones dará lugar al inicio del proceso de cobro
        coactivo, con los costos y medidas cautelares que ello implica. Lo(a) invitamos a
        acercarse a la Secretaría de Hacienda / Tesorería Municipal para obtener su factura
        oficial de pago o acordar facilidades de pago.
    </p>

    <p>Cordialmente,</p>

    <br><br>
    <p>
        _______________________________<br>
        Tesorería Municipal
    </p>
</body>
```

> The letter body is a starting template — municipalities customize wording via the Word export, which is the point of keeping the `.doc` download. Do not add tenant-specific names into the Blade.

- [ ] **Step 2: Verify both exports manually**

With a dev tenant: create a notice via `POST` (or tinker), then hit the `download` and `word` routes. PDF renders; the `.doc` opens in LibreOffice/Word as editable text.

Run: `./vendor/bin/sail artisan test --compact tests/Private/Feature/PersuasiveNoticeControllerTest.php`
Expected: all PASS including `test_word_export_returns_msword_response`.

- [ ] **Step 3: Commit**

```bash
git add resources/views/pdf/treasury/property-tax/PersuasiveNotice.blade.php
git commit -m "feat(treasury): persuasive notice letter view with PDF and Word rendering"
```

---

### Task 20: Persuasive notice Vue pages + nav

**Files:**
- Create: `resources/js/private/pages/treasury/persuasive-notices/Index.vue` (global)
- Create: `resources/js/private/pages/treasury/properties/persuasive-notices/Index.vue`
- Create: `resources/js/private/pages/treasury/properties/persuasive-notices/Create.vue`
- Create: `resources/js/private/pages/treasury/properties/persuasive-notices/Show.vue`
- Modify: `resources/js/private/components/navbars/Treasury.vue`

Model Index/Show on `treasury/properties/invoices/{Index,Show}.vue` and the global list on `treasury/invoices/Index.vue` (same tables, badges, trashed toggle, pagination). The one genuinely new page is Create:

- [ ] **Step 1: Regenerate Wayfinder**

Run: `./vendor/bin/sail artisan wayfinder:generate`

- [ ] **Step 2: Create Create.vue** (year selection + notice date — the v0.1 workflow)

```vue
<script setup lang="ts">
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveNoticeController';
import type { Property } from '@/private/types/treasury/Property';

interface AssessmentPreview {
    fiscal_year: number;
    total_value: number;
    total_interest: number;
    total: number;
}

const props = defineProps<{
    property: Property;
    assessments: AssessmentPreview[];
}>();

const form = useForm({
    years: props.assessments.map((a) => a.fiscal_year),
    notice_date: new Date().toISOString().substring(0, 10),
});

function toggleYear(year: number) {
    const idx = form.years.indexOf(year);
    if (idx >= 0) {
        form.years.splice(idx, 1);
    } else {
        form.years.push(year);
    }
}

const selectedTotal = computed(() =>
    props.assessments
        .filter((a) => form.years.includes(a.fiscal_year))
        .reduce((sum, a) => sum + a.total, 0),
);

function submit() {
    form.post(store(props.property.id).url);
}
</script>

<template>
    <Layout :title="`Nueva Factura Persuasiva — ${property.cadastral_code}`">
        <template #actions>
            <ActionButtons enable-submit :disable-submit="form.years.length === 0" @submit="submit"></ActionButtons>
        </template>

        <form @submit.prevent="submit">
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <label class="form-label">Fecha de la factura</label>
                    <input v-model="form.notice_date" type="date" class="form-control"
                        :class="{ 'is-invalid': form.errors.notice_date }">
                    <div v-if="form.errors.notice_date" class="invalid-feedback">{{ form.errors.notice_date }}</div>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <div><strong>Total seleccionado:</strong> {{ selectedTotal }}</div>
                </div>
            </div>

            <div v-if="form.errors.years" class="alert alert-danger">{{ form.errors.years }}</div>

            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th></th>
                        <th>Vigencia</th>
                        <th>Liquidación</th>
                        <th>Intereses</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="assessment in assessments" :key="assessment.fiscal_year">
                        <td>
                            <input type="checkbox" class="form-check-input"
                                :checked="form.years.includes(assessment.fiscal_year)"
                                @change="toggleYear(assessment.fiscal_year)">
                        </td>
                        <td>{{ assessment.fiscal_year }}</td>
                        <td>{{ assessment.total_value }}</td>
                        <td>{{ assessment.total_interest }}</td>
                        <td>{{ assessment.total }}</td>
                    </tr>
                </tbody>
            </table>
        </form>
    </Layout>
</template>
```

If `@/private/types/treasury/Property` doesn't exist under that path, check `resources/js/private/types/` for the actual Property type location used by `properties/Show.vue` and import from there.

- [ ] **Step 3: Create the two Index pages and Show**

Global `treasury/persuasive-notices/Index.vue`: copy structure from `treasury/invoices/Index.vue`; columns Consecutivo, Código Catastral (link to property), Vigencias, Total, Fecha factura, Estado (trashed badge); row actions: Ver, PDF (`download(...)`), Word (`word(...)`).

Property-scoped `treasury/properties/persuasive-notices/Index.vue`: copy from `treasury/properties/invoices/Index.vue`; add "Nueva Factura Persuasiva" button → `create(property.id)`.

`treasury/properties/persuasive-notices/Show.vue`: copy from `treasury/properties/invoices/Show.vue`; show consecutive, notice_date, years, amount, assessments-with-details table; actions: PDF, Word, trashed toggle, force delete (with `confirm()`).

All Wayfinder imports come from `@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveNoticeController`.

- [ ] **Step 4: Nav entry**

In `navbars/Treasury.vue` add **"Facturas Persuasivas"** → `private.treasury.persuasive_notices.index`, following the existing entry markup (next to Facturas/Estados de Cuenta).

- [ ] **Step 5: Build + full test pass**

```bash
./vendor/bin/sail npm run build
./vendor/bin/sail artisan test --compact tests/Private/Feature/PersuasiveNoticeControllerTest.php
```

- [ ] **Step 6: Commit**

```bash
git add resources/js
git commit -m "feat(treasury): persuasive notice UI pages and nav entry"
```

---

### Task 21: Delete superseded dead legacy code

Only after Phases 1–4 are green. Each file below is dead (its models/tables don't exist in v0.2 and/or its routes are inside the `/* ... */` comment block).

**Files:**
- Delete: `app/Private/Http/Controllers/Treasury/CarteraPredialController.php`
- Delete: `app/Private/Http/Controllers/Treasury/FacturaMasivaController.php`
- Delete: `app/Private/Http/Controllers/Treasury/NotificacionesController.php`
- Delete: `app/Private/Http/Controllers/Treasury/UpdateIgacController.php`
- Delete: `app/Private/Http/Controllers/Treasury/PredialIgacUpdateController.php`
- Delete: `app/Private/Jobs/Treasury/GenerateCarteraPredial.php`
- Delete: `app/Private/Jobs/Treasury/GenerateFacturaMasiva.php`
- Delete: `app/Private/Jobs/Treasury/PredialIgacUpdateJob.php`
- Delete: `app/Private/Jobs/Treasury/ProcessResIgac.php`
- Modify: `routes/private/web/treasury.php` — delete the entire trailing `/* ... */` block
- Delete: `resources/js/private/pages_/Tesoreria/CarteraPredials/` (directory)
- Delete: `resources/js/private/pages_/FacturaMasivas/` (directory, if present)
- Delete: `resources/views/pdf/factura_predial_masiva.blade.php` and `resources/views/pdf/factura_predial_masiva_todos.blade.php` (if present)

- [ ] **Step 1: Verify nothing live references each file before deleting**

```bash
grep -rn "CarteraPredial\|FacturaMasiva\|NotificacionesController\|UpdateIgacController\|PredialIgacUpdate\|ProcessResIgac" \
    app/ routes/ config/ database/ tests/ --include="*.php" | grep -v "pages_\|/\* "
```

Expected: matches only within the files being deleted and the commented route block. If anything else references them (e.g. `MigrateDFU`), **stop and keep that file** — report instead of deleting.

- [ ] **Step 2: Delete and run the full private suite**

```bash
git rm app/Private/Http/Controllers/Treasury/CarteraPredialController.php \
       app/Private/Http/Controllers/Treasury/FacturaMasivaController.php \
       app/Private/Http/Controllers/Treasury/NotificacionesController.php \
       app/Private/Http/Controllers/Treasury/UpdateIgacController.php \
       app/Private/Http/Controllers/Treasury/PredialIgacUpdateController.php \
       app/Private/Jobs/Treasury/GenerateCarteraPredial.php \
       app/Private/Jobs/Treasury/GenerateFacturaMasiva.php \
       app/Private/Jobs/Treasury/PredialIgacUpdateJob.php \
       app/Private/Jobs/Treasury/ProcessResIgac.php
git rm -r resources/js/private/pages_/Tesoreria/CarteraPredials
# plus the other pages_/view files if they exist
```

Edit `routes/private/web/treasury.php` removing the `/* ... */` block, then:

Run: `./vendor/bin/sail artisan test --compact`
Expected: full suite PASS.

- [ ] **Step 3: Commit**

```bash
git add -A
git commit -m "chore(treasury): remove dead v0.1 legacy controllers, jobs and routes superseded by v0.2 features"
```

---

## Out of scope (explicitly)

- `informacion_ant`, `ccpet_adiciones` — skipped per product decision.
- `raw_planillas` / `hum_operadores_planillas_det` (HumanResources payroll) — untouched.
- Archival migration of `predial_transactions`, `resoluciones_igac`, and the 3 historical `facturas_persuasivas` rows — belongs to `MigrateDFU`, not this plan.
- Nuvei payment gateway — separate feature.

## Verification (end of plan)

```bash
./vendor/bin/sail artisan test --compact          # full suite green
./vendor/bin/sail npm run build                   # frontend builds
./vendor/bin/sail php vendor/bin/pint --format agent
```

Manual smoke test on a dev tenant: create a mass invoice generation with `minimum_debt` set → verify skipped entries in the log; upload a real IGAC R1 file → verify details and property changes; generate a bundle → download combined PDF and ZIP; browse Notificaciones and search by owner.
