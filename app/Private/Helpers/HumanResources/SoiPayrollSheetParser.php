<?php

namespace App\Private\Helpers\HumanResources;

use App\Private\Models\HumanResources\PayrollSheet;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class SoiPayrollSheetParser extends PayrollSheetFileParser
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
        $sheet = $this->spreadsheet->getSheetByNameOrThrow('COTIZANTES');

        // Find date
        $regex = '/: (\w+?) - (\d{4}) /';
        preg_match($regex, $sheet->getCell('A2')->getValue(), $matches);
        $mes = $matches[1];
        $vigencia = (int) $matches[2];

        $maxDataRow = $sheet->getHighestDataRow();

        $rowGenerator = $sheet->rangeToArrayYieldRows('A10:DD'.$maxDataRow, calculateFormulas: true, formatData: false);

        foreach ($rowGenerator as $row) {
            // Check for empty rows
            if (count(array_filter($row, fn ($x) => $x !== null)) === 0) {
                continue;   // Ignore empty rows
            }

            $novedades = $this->novedades($row);

            array_push($this->data, [
                'identification_number' => $row[1],
                'identification_type' => 'cc',
                'start_day' => $novedades['dia_inicio'],
                'end_day' => $novedades['dia_fin'],
                'days' => $row[48],
                'is_vacation' => $novedades['vacaciones'] ?? false,
                'is_sick_leave' => $novedades['incapacidad'] ?? false,
                'ibc' => str_replace(['$', '.'], '', $row[49]),
                'arl' => str_replace(['$',  '.'], '', $row[83]),
                'ibc_arl' => str_replace(['$', '.'], '', $row[81]),
                'employee_pension' => str_replace(['$', '.'], '', $row[52]),
                'employer_pension' => 0,
                'total_pension' => str_replace(['$', '.'], '', $row[52]),
                'solidarity_fund' => str_replace(['$', '.'], '', $row[56]),
                'employee_health' => str_replace(['$', '.'], '', $row[71]),
                'employer_health' => str_replace(['$', '.'], '', $row[70]),
                'total_health' => str_replace(['$', '.'], '', $row[72]),
                'payroll_tax_ibc' => 0,
                'cajacf' => str_replace(['$', '.'], '', $row[90]),
                'sena' => str_replace(['$', '.'], '', $row[94]),
                'icbf' => str_replace(['$', '.'], '', $row[98]),
                'technical_institutes' => str_replace(['$', '.'], '', $row[106]),
                'esap' => str_replace(['$', '.'], '', $row[102]),
            ]);
        }

        // Save the extracted data to the table.
        $this->saveToTable();
    }

    private function novedades($row)
    {
        if ($row[14] === 'X') { // INGRESO
            return [
                'dia_inicio' => $row[15],
                'dia_fin' => null,
            ];
        } elseif ($row[16] === 'X') { // RETIRO
            return [
                'dia_inicio' => null,
                'dia_fin' => $row[17],
            ];
        } elseif ($row[31] === 'X') { // INCAPACIDAD
            return [
                'dia_inicio' => $row[32],
                'dia_fin' => $row[33],
                'incapacidad' => true,
            ];
        } elseif ($row[37] === 'X') { // VACACIONES
            return [
                'dia_inicio' => $row[38],
                'dia_fin' => $row[39],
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
