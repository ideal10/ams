<?php

namespace App\Organization\Helpers\GestionHumana;

use App\Organization\Models\GestionHumana\RawPlanilla;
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

        $rowGenerator = $sheet->rangeToArrayYieldRows('A4:CW' . $maxDataRow, calculateFormulas: true, formatData: false);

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
                'documento' => preg_replace('/\D/', '', $row[1]),
                'dia_inicio' => $novedades['dia_inicio'],
                'dia_fin' => $novedades['dia_fin'],
                'dias' => $row[52],
                'vacaciones' => $novedades['vacaciones'] ?? false,
                'incapacidad' => $novedades['incapacidad'] ?? false,
                'ibc' => str_replace(['$', '.'], '', $row[60]),
                'arl' => str_replace(['$',  '.'], '', $row[85]),
                'ibc_arl' => str_replace(['$','.'], '', $row[62]),
                'pension_empleado' => str_replace(['$', '.'], '', $row[70]),
                'pension_empresa' => 0,
                'pension_total' => str_replace(['$', '.'], '', $row[70]),
                'fondo_solidaridad' => str_replace(['$', '.'], '', ($row[71]*2)),
                'salud_empleado' => str_replace(['$', '.'], '', $row[75]),
                'salud_empresa' => 0,
                'salud_total' => str_replace(['$', '.'], '', $row[75]),
                'ibc_parafiscales' => str_replace(['$', '.'], '', $row[64]),
                'cajacf' => str_replace(['$', '.'], '', $row[93]),
                'sena' => str_replace(['$', '.'], '', $row[87]),
                'icbf' => str_replace(['$', '.'], '', $row[91]),
                'instecnicos' => str_replace(['$', '.'], '', $row[95]),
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
        } else if ($row[23] === 'X') { // RETIRO
            return [
                'dia_inicio' => null,
                'dia_fin' => date('d', strtotime($row[24])),
            ];
        } else if ($row[36] === 'X') { // INCAPACIDAD
            return [
                'dia_inicio' => date('d', strtotime($row[37])),
                'dia_fin' => date('d', strtotime($row[38])),
                'incapacidad' => true
            ];
        } else if ($row[42] === 'X') { // VACACIONES
            return [
                'dia_inicio' => $row[43],
                'dia_fin' => $row[44],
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
