<?php

namespace App\Helpers\GestionHumana;

use App\Models\GestionHumana\RawPlanilla;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class ParseAsopagosPlanilla extends ParsePlanilla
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
        $sheet = $this->spreadsheet->getSheetByNameOrThrow('Detalle Planilla Excel');

        $maxDataRow = $sheet->getHighestDataRow();

        $rowGenerator = $sheet->rangeToArrayYieldRows('A18:DB' . $maxDataRow, calculateFormulas: true, formatData: false);

        foreach ($rowGenerator as $row) {
            // Check for empty rows
            if (count(array_filter($row, function ($value) {
                return $value !== null;
            })) === 0) {
                continue;   // Ignore empty rows
            }

            // Check for invalid rows
            if (substr($row[1], 0, 2) !== 'CC') {
                continue;   // Ignore invalid rows
            }

            $novedades = $this->novedades($row);

            array_push($this->data, [
                'documento' => str_replace(['CC', ' '], '', $row[1]),
                'dia_inicio' => $novedades['dia_inicio'],
                'dia_fin' => $novedades['dia_fin'],
                'dias' => $row[74],
                'vacaciones' => $novedades['vacaciones'] ?? false,
                'incapacidad' => $novedades['incapacidad'] ?? false,
                'ibc' => str_replace(['$', '.'], '', $row[79]),
                'arl' => str_replace(['$',  '.'], '', $row[93]),
                'ibc_arl' => str_replace(['$','.'], '', $row[92]),
                'pension_empleado' => str_replace(['$', '.'], '', $row[80]),
                'pension_empresa' => 0,
                'pension_total' => str_replace(['$', '.'], '', $row[83]),
                'fondo_solidaridad' => str_replace(['$', '.'], '', $row[84]),
                'salud_empleado' => str_replace(['$', '.'], '', $row[88]),
                'salud_empresa' => 0,
                'salud_total' => str_replace(['$', '.'], '', $row[88]),
                'ibc_parafiscales' => str_replace(['$', '.'], '', $row[95]),
                'cajacf' => str_replace(['$', '.'], '', $row[91]),
                'sena' => str_replace(['$', '.'], '', $row[96]),
                'icbf' => str_replace(['$', '.'], '', $row[97]),
                'instecnicos' => str_replace(['$', '.'], '', $row[99]),
                'esap' => str_replace(['$', '.'], '', $row[98]),
            ]);
        }

        // Save the extracted data to the table.
        $this->saveToTable();
    }

    private function novedades($row)
    {
        if ($row[15] === 'X') { // INGRESO
            return [
                'dia_inicio' => date('d', strtotime($row[16])),
                'dia_fin' => null,
            ];
        } else if ($row[19] === 'X') { // RETIRO
            return [
                'dia_inicio' => null,
                'dia_fin' => date('d', strtotime($row[22])),
            ];
        } else if ($row[47] === 'X') { // INCAPACIDAD
            return [
                'dia_inicio' => date('d', strtotime($row[48])),
                'dia_fin' => date('d', strtotime($row[51])),
                'incapacidad' => true
            ];
        } else if ($row[61] === 'X') { // VACACIONES
            return [
                'dia_inicio' => $row[62],
                'dia_fin' => $row[63],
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
