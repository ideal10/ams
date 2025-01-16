<?php

namespace App\Helpers\GestionHumana;

use App\Models\GestionHumana\RawPlanilla;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class ParseAportesEnLineaPlanilla extends ParsePlanilla
{
    protected Spreadsheet $spreadsheet;

    public function __construct(string $path, RawPlanilla $rawPlanilla)
    {
        $this->path = $path;
        $this->rawPlanilla = $rawPlanilla;

        // Open file
        $this->spreadsheet = IOFactory::load(Storage::path($path));
    }

    public function parse()
    {
        // Parse the file.
        $sheet = $this->spreadsheet->getSheetByNameOrThrow('Informe');
        $maxDataRow = $sheet->getHighestDataRow() - 1; // Exclude totales row
        $rowGenerator = $sheet->rangeToArrayYieldRows('A11:DJ' . $maxDataRow, calculateFormulas: true, formatData: false);

        foreach ($rowGenerator as $row) {
            // Check for empty rows
            if (count(array_filter($row, function ($value) {
                return $value !== null;
            })) === 0) {
                continue;   // Ignore empty rows
            }

            $novedades = $this->novedades($row);

            array_push($this->data, [
                'documento' => $row[6],
                'dia_inicio' => $novedades['dia_inicio'],
                'dia_fin' => $novedades['dia_fin'],
                'dias' => $row[56],
                'vacaciones' => $novedades['vacaciones'] ?? false,
                'incapacidad' => $novedades['incapacidad'] ?? false,
                'ibc' => str_replace(['$', '.'], '', $row[57]),
                'arl' => str_replace(['$',  '.'], '', $row[101]),
                'ibc_arl' => str_replace(['$','.'], '', $row[98]),
                'pension_empleado' => str_replace(['$', '.'], '', $row[66]),
                'pension_empresa' => str_replace(['$', '.'], '', $row[70]),
                'pension_total' => str_replace(['$', '.'], '', $row[71]),
                'fondo_solidaridad' => str_replace(['$', '.'], '', $row[64]),
                'salud_empleado' => str_replace(['$', '.'], '', $row[82]),
                'salud_empresa' => str_replace(['$', '.'], '', $row[84]),
                'salud_total' => str_replace(['$', '.'], '', $row[85]),
                'ibc_parafiscales' => str_replace(['$', '.'], '', $row[103]),
                'cajacf' => str_replace(['$', '.'], '', $row[93]),
                'sena' => str_replace(['$', '.'], '', $row[105]),
                'icbf' => str_replace(['$', '.'], '', $row[107]),
                'instecnicos' => str_replace(['$', '.'], '', $row[111]),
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
        } else if ($row[23] === 'X') { // RETIRO
            return [
                'dia_inicio' => null,
                'dia_fin' => $row[24],
            ];
        } else if ($row[35] === 'X') { // INCAPACIDAD
            return [
                'dia_inicio' => $row[36],
                'dia_fin' => $row[37],
                'incapacidad' => true
            ];
        } else if ($row[41] === 'X') { // VACACIONES
            return [
                'dia_inicio' => $row[42],
                'dia_fin' => $row[43],
                'vacaciones' => true
            ];
        } else {
            return [
                'dia_inicio' => null,
                'dia_fin' => null,
            ];
        }
    }
}
