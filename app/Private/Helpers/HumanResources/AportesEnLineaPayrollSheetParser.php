<?php

namespace App\Private\Helpers\HumanResources;

use App\Private\Models\HumanResources\PayrollSheet;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class AportesEnLineaPayrollSheetParser extends PayrollSheetFileParser
{
    protected Spreadsheet $spreadsheet;

    public function __construct(string $path, PayrollSheet $payrollSheet)
    {
        $this->path = $path;
        $this->payrollSheet = $payrollSheet;

        // Open file
        $this->spreadsheet = IOFactory::load(Storage::path($path));
    }

    public function parse(): void
    {
        // Parse the file.
        $sheet = $this->spreadsheet->getSheetByNameOrThrow('Informe');
        $maxDataRow = $sheet->getHighestDataRow() - 1; // Exclude totales row
        $rowGenerator = $sheet->rangeToArrayYieldRows('A11:DJ'.$maxDataRow, calculateFormulas: true, formatData: false);

        foreach ($rowGenerator as $row) {
            // Check for empty rows
            if (count(array_filter($row, fn ($x) => $x !== null)) === 0) {
                continue;   // Ignore empty rows
            }

            $novedades = $this->novedades($row);

            array_push($this->data, [
                'identification_number' => $row[6],
                'identification_type' => 'cc',
                'start_day' => $novedades['dia_inicio'],
                'end_day' => $novedades['dia_fin'],
                'days' => $row[56],
                'is_vacation' => $novedades['vacaciones'] ?? false,
                'is_sick_leave' => $novedades['incapacidad'] ?? false,
                'ibc' => str_replace(['$', '.'], '', $row[57]),
                'arl' => str_replace(['$',  '.'], '', $row[101]),
                'ibc_arl' => str_replace(['$', '.'], '', $row[98]),
                'employee_pension' => str_replace(['$', '.'], '', $row[66]),
                'employer_pension' => str_replace(['$', '.'], '', $row[70]),
                'total_pension' => str_replace(['$', '.'], '', $row[71]),
                'solidarity_fund' => str_replace(['$', '.'], '', $row[64]),
                'employee_health' => str_replace(['$', '.'], '', $row[82]),
                'employer_health' => str_replace(['$', '.'], '', $row[84]),
                'total_health' => str_replace(['$', '.'], '', $row[85]),
                'payroll_tax_ibc' => str_replace(['$', '.'], '', $row[103]),
                'cajacf' => str_replace(['$', '.'], '', $row[93]),
                'sena' => str_replace(['$', '.'], '', $row[105]),
                'icbf' => str_replace(['$', '.'], '', $row[107]),
                'technical_institutes' => str_replace(['$', '.'], '', $row[111]),
                'esap' => str_replace(['$', '.'], '', $row[109]),
            ]);
        }

        // Save the extracted data to the table.
        $this->saveToTable();
    }

    private function novedades($row)
    {
        if ($row[21] === 'X') { // INGRESO
            return [
                'dia_inicio' => $row[22],
                'dia_fin' => null,
            ];
        } elseif ($row[23] === 'X') { // RETIRO
            return [
                'dia_inicio' => null,
                'dia_fin' => $row[24],
            ];
        } elseif ($row[35] === 'X') { // INCAPACIDAD
            return [
                'dia_inicio' => $row[36],
                'dia_fin' => $row[37],
                'incapacidad' => true,
            ];
        } elseif ($row[41] === 'X') { // VACACIONES
            return [
                'dia_inicio' => $row[42],
                'dia_fin' => $row[43],
                'vacaciones' => true,
            ];
        } else {
            return [
                'dia_inicio' => null,
                'dia_fin' => null,
            ];
        }
    }
}
