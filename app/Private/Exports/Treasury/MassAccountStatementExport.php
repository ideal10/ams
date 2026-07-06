<?php

namespace App\Private\Exports\Treasury;

use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MassAccountStatementExport
{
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
