<?php

namespace App\Helpers\GestionHumana;

use App\Models\GestionHumana\RawPlanilla;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class ParseSOIPlanilla extends ParsePlanilla
{
    protected Spreadsheet $spreadsheet;

    public function __construct(string $path, RawPlanilla $rawPlanilla)
    {
        $this->path = $path;
        $this->rawPlanilla = $rawPlanilla;

        // Open file
        $this->spreadsheet = IOFactory::load(Storage::path($path));

        $this->parse();
    }

    public function parse()
    {
        // Parse the file.
        $sheet = $this->spreadsheet->getSheetByNameOrThrow('COTIZANTES');

        // Find date
        $regex = '/: (\w+?) - (\d{4}) /';
        preg_match($regex, $sheet->getCell('A2')->getValue(), $matches);
        $mes = $matches[1];
        $vigencia = (int) $matches[2];

        $maxDataRow = $sheet->getHighestDataRow();

        $rowGenerator = $sheet->rangeToArrayYieldRows('A10:DD' . $maxDataRow, calculateFormulas: true, formatData: false);

        foreach ($rowGenerator as $row) {
            // Check for empty rows
            if (count(array_filter($row, function ($value) {
                return $value !== null;
            })) === 0) {
                continue;   // Ignore empty rows
            }

            $novedades = $this->novedades($row);

            array_push($this->data, [
                'documento' => $row[1],
                'dia_inicio' => $novedades['dia_inicio'],
                'dia_fin' => $novedades['dia_fin'],
                'dias' => $row[48],
                'vacaciones' => $novedades['vacaciones'] ?? false,
                'incapacidad' => $novedades['incapacidad'] ?? false,
                'ibc' => str_replace(['$', '.'], '', $row[49]),
                'arl' => str_replace(['$',  '.'], '', $row[83]),
                'ibc_arl' => str_replace(['$','.'], '', $row[81]),
                'pension_empleado' => str_replace(['$', '.'], '', $row[52]),
                'pension_empresa' => 0,
                'pension_total' => str_replace(['$', '.'], '', $row[52]),
                'fondo_solidaridad' => str_replace(['$', '.'], '', $row[56]),
                'salud_empleado' => str_replace(['$', '.'], '', $row[71]),
                'salud_empresa' => str_replace(['$', '.'], '', $row[70]),
                'salud_total' => str_replace(['$', '.'], '', $row[72]),
                'ibc_parafiscales' => 0,
                'cajacf' => str_replace(['$', '.'], '', $row[90]),
                'sena' => str_replace(['$', '.'], '', $row[94]),
                'icbf' => str_replace(['$', '.'], '', $row[98]),
                'instecnicos' => str_replace(['$', '.'], '', $row[106]),
                'esap' => str_replace(['$', '.'], '', $row[102]),
            ]);
        }

        // Save the extracted data to the table.
        $this->save_to_table();
    }

    private function novedades($row)
    {
        if ($row[14] === 'X') { // INGRESO
            return [
                'dia_inicio' => $row[15],
                'dia_fin' => null,
            ];
        } else if ($row[16] === 'X') { // RETIRO
            return [
                'dia_inicio' => null,
                'dia_fin' => $row[17],
            ];
        } else if ($row[31] === 'X') { // INCAPACIDAD
            return [
                'dia_inicio' => $row[32],
                'dia_fin' => $row[33],
                'incapacidad' => true
            ];
        } else if ($row[37] === 'X') { // VACACIONES
            return [
                'dia_inicio' => $row[38],
                'dia_fin' => $row[39],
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
