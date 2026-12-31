<?php

namespace App\Office\Exports\Treasury;

use App\Office\Helpers\Treasury\AssessmentLiquidationTable;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use PhpOffice\PhpSpreadsheet\Settings;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MassAccountStatementExport
{
    public function generate(MassAccountStatementGeneration $generation): string
    {
        // Offload cell storage to disk instead of PhpSpreadsheet's in-memory-only
        // default — a batch spanning thousands of properties across 3 sheets can
        // otherwise exceed the queue worker's memory limit.
        Settings::setCache(new SpreadsheetCellCache);

        try {
            return $this->buildWorkbook($generation);
        } finally {
            Settings::setCache(null);
        }
    }

    private function buildWorkbook(MassAccountStatementGeneration $generation): string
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
                $yearAmounts = array_column($statement->printedYearAmounts(), null, 'fiscal_year');
                $summaryRows = AssessmentLiquidationTable::summaryRows($yearAmounts);

                foreach ($statement->assessments as $assessment) {
                    $property = $assessment->record->property;
                    $owner = $property?->owners
                        ?->sortByDesc('fiscal_year')
                        ->sortByDesc('is_main')
                        ->first();

                    $amounts = $yearAmounts[(int) $assessment->fiscal_year];
                    $sums = $summaryRows[(int) $assessment->fiscal_year];

                    $detail->fromArray([
                        $property?->cadastral_code,
                        $property?->registration_number,
                        $owner?->name,
                        $owner?->identification_number,
                        $assessment->record->address,
                        $assessment->fiscal_year,
                        $amounts['appraisal'],
                        $amounts['gross_property'],
                        $amounts['fire_department'],
                        $amounts['environmental'],
                        $amounts['street_lighting'],
                        $sums['total_value'],
                        $assessment->days_of_delay,
                        $amounts['property_interest'],
                        $amounts['fire_department_interest'],
                        $amounts['environmental_interest'],
                        0,
                        $sums['total_interest'],
                        $sums['total_incentive_discount'],
                        $sums['total_interest_discount'],
                        $sums['total'],
                    ], null, "A{$row}", true);

                    $year = $assessment->fiscal_year;
                    $totalsByYear[$year] ??= ['count' => 0, 'value' => 0, 'interest' => 0, 'total' => 0];
                    $totalsByYear[$year]['count']++;
                    $totalsByYear[$year]['value'] += $sums['total_value'];
                    $totalsByYear[$year]['interest'] += $sums['total_interest'];
                    $totalsByYear[$year]['total'] += $sums['total'];

                    // Accumulate per-property cartera data
                    $code = $property?->cadastral_code ?? $property?->id ?? 'unknown';
                    $byProperty[$code] ??= [
                        'cadastral_code' => $property?->cadastral_code,
                        'registration_number' => $property?->registration_number,
                        'owner_name' => $owner?->name,
                        'owner_doc' => $owner?->identification_number,
                        'address' => $assessment->record->address,
                        'years' => [],
                        'total_value' => 0,
                        'total_interest' => 0,
                        'total_incentive_discount' => 0,
                        'total_interest_discount' => 0,
                        'total' => 0,
                    ];
                    $byProperty[$code]['years'][] = $assessment->fiscal_year;
                    $byProperty[$code]['total_value'] += $sums['total_value'];
                    $byProperty[$code]['total_interest'] += $sums['total_interest'];
                    $byProperty[$code]['total_incentive_discount'] += $sums['total_incentive_discount'];
                    $byProperty[$code]['total_interest_discount'] += $sums['total_interest_discount'];
                    $byProperty[$code]['total'] += $sums['total'];

                    $row++;
                }
            });

        // ── Resumen sheet ────────────────────────────────────────────────
        $summary = $spreadsheet->createSheet();
        $summary->setTitle('Resumen');
        $summary->fromArray(['Vigencia', 'Liquidaciones', 'Total Liquidación', 'Total Intereses', 'Total'], null, 'A1');

        ksort($totalsByYear);
        $summaryRow = 2;
        $grand = ['count' => 0, 'value' => 0, 'interest' => 0, 'total' => 0];

        foreach ($totalsByYear as $year => $totals) {
            $summary->fromArray([
                $year, $totals['count'],
                $totals['value'],
                $totals['interest'],
                $totals['total'],
            ], null, "A{$summaryRow}", true);
            $grand['count'] += $totals['count'];
            $grand['value'] += $totals['value'];
            $grand['interest'] += $totals['interest'];
            $grand['total'] += $totals['total'];
            $summaryRow++;
        }

        $summary->fromArray(
            [
                'TOTAL', $grand['count'],
                $grand['value'],
                $grand['interest'],
                $grand['total'],
            ],
            null,
            "A{$summaryRow}",
            true,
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
            ], null, "A{$carteraRow}", true);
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
     * @param  string[]  $moneyColumns  Column letters to format as currency (#,##0)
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
                    ->setFormatCode('#,##0');
            }
        }
    }
}
