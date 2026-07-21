<?php

namespace App\Private\Helpers\HumanResources;

use App\Private\Models\HumanResources\PayrollSheet;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class AsopagosPayrollSheetParser extends PayrollSheetFileParser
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
        $sheet = $this->spreadsheet->getSheetByNameOrThrow('Detalle Planilla Excel');

        $maxDataRow = $sheet->getHighestDataRow();

        $rowGenerator = $sheet->rangeToArrayYieldRows('A4:CW'.$maxDataRow, calculateFormulas: true, formatData: false);

        foreach ($rowGenerator as $row) {
            // Check for empty rows
            if (count(array_filter($row, fn ($x) => $x !== null)) === 0) {
                continue;   // Ignore empty rows
            }

            // Check for invalid rows
            if (strtoupper(substr(trim($row[0]), 0, 2)) !== 'CC') {
                continue;
            }

            $novedades = $this->novedades($row);

            array_push($this->data, [
                'identification_number' => preg_replace('/\D/', '', $row[1]),
                'identification_type' => 'cc',
                'start_day' => $novedades['dia_inicio'],
                'end_day' => $novedades['dia_fin'],
                'days' => $row[52],
                'is_vacation' => $novedades['vacaciones'] ?? false,
                'is_sick_leave' => $novedades['incapacidad'] ?? false,
                'ibc' => str_replace(['$', '.'], '', $row[60]),
                'arl' => str_replace(['$',  '.'], '', $row[85]),
                'ibc_arl' => str_replace(['$', '.'], '', $row[62]),
                'employee_pension' => str_replace(['$', '.'], '', $row[70]),
                'employer_pension' => 0,
                'total_pension' => str_replace(['$', '.'], '', $row[70]),
                'solidarity_fund' => str_replace(['$', '.'], '', ($row[71] * 2)),
                'employee_health' => str_replace(['$', '.'], '', $row[75]),
                'employer_health' => 0,
                'total_health' => str_replace(['$', '.'], '', $row[75]),
                'payroll_tax_ibc' => str_replace(['$', '.'], '', $row[64]),
                'cajacf' => str_replace(['$', '.'], '', $row[93]),
                'sena' => str_replace(['$', '.'], '', $row[87]),
                'icbf' => str_replace(['$', '.'], '', $row[91]),
                'technical_institutes' => str_replace(['$', '.'], '', $row[95]),
                'esap' => str_replace(['$', '.'], '', $row[89]),
            ]);
        }

        // Save the extracted data to the table.
        $this->saveToTable();
    }

    private function novedades($row)
    {
        if ($row[21] === 'X') { // INGRESO
            return [
                'dia_inicio' => date('d', strtotime($row[22])),
                'dia_fin' => null,
            ];
        } elseif ($row[23] === 'X') { // RETIRO
            return [
                'dia_inicio' => null,
                'dia_fin' => date('d', strtotime($row[24])),
            ];
        } elseif ($row[36] === 'X') { // INCAPACIDAD
            return [
                'dia_inicio' => date('d', strtotime($row[37])),
                'dia_fin' => date('d', strtotime($row[38])),
                'incapacidad' => true,
            ];
        } elseif ($row[42] === 'X') { // VACACIONES
            return [
                'dia_inicio' => $row[43],
                'dia_fin' => $row[44],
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
