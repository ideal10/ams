<?php

namespace App\Private\Exports\Treasury;

use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MassAccountStatementExport
{
    /**
     * Generate the XLSX file and return the storage-relative path.
     */
    public function generate(MassAccountStatementGeneration $generation): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->fromArray([
            'Código Catastral',
            'Vigencia',
            'Avalúo',
            'Total Liquidación',
            'Total Intereses',
            'Días de Mora',
            'Desc. Incentivo',
            'Desc. Intereses',
            'Total',
            'Fecha Generación',
        ], null, 'A1');

        $row = 2;

        AccountStatement::where('mass_account_statement_generation_id', $generation->id)
            ->with('assessments.record.property')
            ->each(function (AccountStatement $statement) use ($sheet, &$row) {
                foreach ($statement->assessments as $assessment) {
                    $sheet->fromArray([
                        $assessment->record->property?->cadastral_code,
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

                    $row++;
                }
            });

        $directory = storage_path('app/private/mass-account-statements');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $filename = $directory.'/'.$generation->id.'.xlsx';

        (new Xlsx($spreadsheet))->save($filename);

        return 'private/mass-account-statements/'.$generation->id.'.xlsx';
    }
}
