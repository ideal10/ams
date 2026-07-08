# Cartera XLSX Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a "Cartera" sheet (one aggregated row per property) and pretty-print all sheets in `MassAccountStatementExport`.

**Architecture:** The existing export already iterates every `AccountStatement` and its assessments in one `each()` pass. We collect a `$byProperty` map in that same pass — no extra queries. After the pass, we insert the Cartera sheet at index 0 (making it the first sheet the user sees), then apply consistent header/column styling to all three sheets via a private helper.

**Tech Stack:** PHP 8.5, PhpSpreadsheet (`PhpOffice\PhpSpreadsheet`), PHPUnit 13, Laravel 13 tenant test case.

---

## File Map

| Action   | File                                                                   | Responsibility                                  |
|----------|------------------------------------------------------------------------|-------------------------------------------------|
| Modify   | `app/Private/Exports/Treasury/MassAccountStatementExport.php`          | Add Cartera sheet + pretty printing             |
| Modify   | `tests/Private/Feature/MassGenerationExportsTest.php`                  | Add test for Cartera sheet structure            |

No migration, no new model, no new route, no Vue changes needed.

---

### Task 1: Write the failing test

**Files:**
- Modify: `tests/Private/Feature/MassGenerationExportsTest.php`

- [ ] **Step 1: Add the new test method**

Open `tests/Private/Feature/MassGenerationExportsTest.php` and append this method inside the class, after the existing `test_statement_export_contains_owner_and_concept_columns_and_summary_sheet` method:

```php
public function test_statement_export_cartera_sheet_aggregates_per_property(): void
{
    Carbon::setTestNow(Carbon::parse('2026-02-01'));

    $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
    RateSetting::create([
        'type' => 'property', 'value' => 10, 'divisor' => 1000,
        'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
        'statute_id' => $statute->id,
    ]);

    PropertyFactory::new()
        ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'JUAN PEREZ', 'identification_number' => '111'])
        ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000, 'address' => 'CALLE 1'])
        ->create();

    PropertyFactory::new()
        ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'ANA GOMEZ', 'identification_number' => '222'])
        ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 20000, 'address' => 'CARRERA 2'])
        ->create();

    $generation = MassAccountStatementGeneration::create([]);
    (new GenerateMassAccountStatements($generation))->handle(app(PropertyTaxDocumentGenerationService::class));
    $path = (new MassAccountStatementExport)->generate($generation->refresh());

    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load(storage_path('app/'.$path));

    // Cartera must be the first sheet the user sees
    $this->assertEquals('Cartera', $spreadsheet->getSheet(0)->getTitle());

    $cartera = $spreadsheet->getSheetByName('Cartera');
    $this->assertNotNull($cartera);

    // Headers present
    $headers = $cartera->rangeToArray('A1:L1')[0];
    $this->assertContains('Código Catastral', $headers);
    $this->assertContains('Propietario', $headers);
    $this->assertContains('Vigencias', $headers);
    $this->assertContains('Total', $headers);

    // One row per property: header + 2 data rows = highest row 3
    $this->assertEquals(3, $cartera->getHighestRow());

    // Both owner names appear somewhere in column C (Propietario)
    $names = array_column($cartera->rangeToArray('C1:C3'), 0);
    $this->assertContains('JUAN PEREZ', $names);
    $this->assertContains('ANA GOMEZ', $names);
}
```

- [ ] **Step 2: Run the test to confirm it fails**

```bash
./vendor/bin/sail php artisan test --compact tests/Private/Feature/MassGenerationExportsTest.php --filter=test_statement_export_cartera_sheet_aggregates_per_property
```

Expected: **FAIL** — "Cartera" sheet does not exist yet.

---

### Task 2: Implement the Cartera sheet

**Files:**
- Modify: `app/Private/Exports/Treasury/MassAccountStatementExport.php`

- [ ] **Step 1: Replace the full file contents**

Replace the entire file with the implementation below. The key changes are:
1. A `$byProperty` array accumulated in the same `each()` pass.
2. A `Cartera` sheet built after the Summary sheet, inserted at position 0.
3. A private `applySheetStyle()` helper applied to all three sheets.

```php
<?php

namespace App\Private\Exports\Treasury;

use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MassAccountStatementExport
{
    public function generate(MassAccountStatementGeneration $generation): string
    {
        $spreadsheet = new Spreadsheet;

        // ── Detalle sheet ────────────────────────────────────────────────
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
        $totalsByYear = [];
        $byProperty = [];

        AccountStatement::where('mass_account_statement_generation_id', $generation->id)
            ->with(['assessments.details', 'assessments.record.property.owners'])
            ->each(function (AccountStatement $statement) use ($detail, &$row, &$totalsByYear, &$byProperty) {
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

                    // Accumulate per-property cartera data
                    $code = $property?->cadastral_code ?? $property?->id ?? 'unknown';
                    $byProperty[$code] ??= [
                        'cadastral_code' => $property?->cadastral_code,
                        'registration_number' => $property?->registration_number,
                        'owner_name' => $owner?->name,
                        'owner_doc' => $owner?->identification_number,
                        'address' => $assessment->record->address,
                        'years' => [],
                        'total_value' => 0.0,
                        'total_interest' => 0.0,
                        'total_incentive_discount' => 0.0,
                        'total_interest_discount' => 0.0,
                        'total' => 0.0,
                    ];
                    $byProperty[$code]['years'][] = $assessment->fiscal_year;
                    $byProperty[$code]['total_value'] += (float) $assessment->total_value;
                    $byProperty[$code]['total_interest'] += (float) $assessment->total_interest;
                    $byProperty[$code]['total_incentive_discount'] += (float) $assessment->total_incentive_discount;
                    $byProperty[$code]['total_interest_discount'] += (float) $assessment->total_interest_discount;
                    $byProperty[$code]['total'] += (float) $assessment->total;

                    $row++;
                }
            });

        // ── Resumen sheet ────────────────────────────────────────────────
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

        $summary->fromArray(
            ['TOTAL', $grand['count'], $grand['value'], $grand['interest'], $grand['total']],
            null,
            "A{$summaryRow}"
        );

        // ── Cartera sheet (aggregated per property, inserted first) ──────
        $cartera = $spreadsheet->createSheet(0);
        $cartera->setTitle('Cartera');

        $cartera->fromArray([
            'Código Catastral', 'Matrícula', 'Propietario', 'Documento', 'Dirección',
            'Vigencias', '# Vigencias', 'Total Liquidación', 'Total Intereses',
            'Desc. Incentivo', 'Desc. Intereses', 'Total',
        ], null, 'A1');

        ksort($byProperty);
        $carteraRow = 2;
        foreach ($byProperty as $data) {
            $years = array_unique($data['years']);
            sort($years);
            $cartera->fromArray([
                $data['cadastral_code'],
                $data['registration_number'],
                $data['owner_name'],
                $data['owner_doc'],
                $data['address'],
                implode(', ', $years),
                count($years),
                $data['total_value'],
                $data['total_interest'],
                $data['total_incentive_discount'],
                $data['total_interest_discount'],
                $data['total'],
            ], null, "A{$carteraRow}");
            $carteraRow++;
        }

        // ── Pretty printing ──────────────────────────────────────────────
        self::applySheetStyle($cartera, 'A1:L1', ['H', 'I', 'J', 'K', 'L']);
        self::applySheetStyle($detail, 'A1:U1', ['G', 'H', 'I', 'J', 'K', 'L', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U']);
        self::applySheetStyle($summary, 'A1:E1', ['C', 'D', 'E']);

        $spreadsheet->setActiveSheetIndex(0);

        // ── Save ─────────────────────────────────────────────────────────
        $directory = storage_path('app/private/mass-account-statements');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $filename = $directory.'/'.$generation->id.'.xlsx';

        (new Xlsx($spreadsheet))->save($filename);

        return 'private/mass-account-statements/'.$generation->id.'.xlsx';
    }

    /**
     * @param  string[]  $moneyColumns  Column letters to format as currency (#,##0.00)
     */
    private static function applySheetStyle(Worksheet $sheet, string $headerRange, array $moneyColumns): void
    {
        $sheet->getStyle($headerRange)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'D9E1F2'],
            ],
        ]);

        $sheet->freezePane('A2');

        $highestCol = $sheet->getHighestColumn();
        for ($col = 'A'; $col <= $highestCol; $col++) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
            if ($col === 'Z') {
                break;
            }
        }

        $lastRow = $sheet->getHighestRow();
        if ($lastRow > 1) {
            foreach ($moneyColumns as $colLetter) {
                $sheet->getStyle("{$colLetter}2:{$colLetter}{$lastRow}")
                    ->getNumberFormat()
                    ->setFormatCode('#,##0.00');
            }
        }
    }
}
```

- [ ] **Step 2: Run Pint to fix formatting**

```bash
./vendor/bin/sail vendor/bin/pint --dirty --format agent
```

- [ ] **Step 3: Run both export tests**

```bash
./vendor/bin/sail php artisan test --compact tests/Private/Feature/MassGenerationExportsTest.php
```

Expected: **2 PASS** (existing test + new cartera test).

- [ ] **Step 4: Commit**

```bash
git add app/Private/Exports/Treasury/MassAccountStatementExport.php \
        tests/Private/Feature/MassGenerationExportsTest.php
git commit -m "feat(treasury): add Cartera sheet and pretty printing to mass account statement xlsx"
```

---

## Self-Review

**Spec coverage:**
- ✅ Cartera sheet with one aggregated row per property
- ✅ Columns: Código Catastral, Matrícula, Propietario, Documento, Dirección, Vigencias, # Vigencias, Total Liquidación, Total Intereses, Desc. Incentivo, Desc. Intereses, Total
- ✅ Cartera is the first sheet (user opens to it)
- ✅ Pretty printing: bold blue headers, freeze pane, auto-column widths, currency format on monetary columns
- ✅ Existing Detalle + Resumen sheets unchanged in content, now pretty-printed too
- ✅ Test verifies: sheet exists as first, correct headers, one row per property, both owner names appear

**No placeholder scan issues** — all code is complete.

**Type consistency** — `applySheetStyle` is called identically in all three callsites; the `$byProperty` keys used in building the Cartera rows exactly match the keys set in the accumulation block.
