<?php

namespace App\Exports;

use App\Models\Tesoreria\CarteraPredial;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Color;
use Illuminate\Support\Facades\Storage;

class CarteraPredialResumenExport implements FromGenerator, WithHeadings, WithStyles, WithColumnFormatting, ShouldAutoSize
{
    use Exportable;

    private $carteraPredial;

    public function __construct(CarteraPredial $carteraPredial)
    {
        $this->carteraPredial = $carteraPredial;
    }

    public function headings(): array
    {
        return [
            'Cedula catastral',
            'Matricula inmobiliaria',
            'Documento',
            'Nombre',
            'Direccion',
            'Mín. de vigencia',
            'Máx. de vigencia2',
            'Suma de predial',
            'Suma de predial_descuento',
            'Suma de bomberil',
            'Suma de ambiental',
            'Suma de predial_intereses',
            'Suma de predial_descuento_intereses',
            'Suma de bomberil_intereses',
            'Suma de bomberil_descuento_intereses',
            'Suma de ambiental_intereses',
            'Suma de ambiental_descuento_intereses',
            'Suma de descuento_intereses',
            'Suma de total_intereses',
            'Suma de total_liquidacion'
        ];
    }

    public function generator(): \Generator
    {
        $file = Storage::path($this->carteraPredial->path);
        if (($handle = fopen($file, "r")) !== FALSE) {
            fgetcsv($handle, 0, ","); // skip headings
            
            $currentGroupKey = null;
            $currentData = null;

            while (($row = fgetcsv($handle, 0, ",")) !== FALSE) {
                // We use predio_id or index 0 to group, since it uniquely identifies the predio
                $groupKey = $row[0]; 

                if ($currentGroupKey !== $groupKey) {
                    if ($currentData !== null) {
                        yield $this->formatRow($currentData);
                    }
                    $currentGroupKey = $groupKey;
                    $currentData = [
                        'cedula_catastral' => $row[1],
                        'matricula_inmobiliaria' => $row[2],
                        'documento' => $row[4],
                        'nombre' => $row[5],
                        'direccion' => $row[3],
                        'min_vigencia' => (int)$row[6],
                        'max_vigencia' => (int)$row[6],
                        'sum_predial' => (float)$row[9],
                        'sum_predial_descuento' => (float)$row[10],
                        'sum_bomberil' => (float)$row[11],
                        'sum_ambiental' => (float)$row[12],
                        'sum_predial_intereses' => (float)$row[16],
                        'sum_predial_descuento_intereses' => (float)$row[17],
                        'sum_bomberil_intereses' => (float)$row[18],
                        'sum_bomberil_descuento_intereses' => (float)$row[19],
                        'sum_ambiental_intereses' => (float)$row[20],
                        'sum_ambiental_descuento_intereses' => (float)$row[21],
                        'sum_descuento_intereses' => (float)$row[22],
                        'sum_total_intereses' => (float)$row[23],
                        'sum_total_liquidacion' => (float)$row[14],
                    ];
                } else {
                    $vigencia = (int)$row[6];
                    if ($vigencia < $currentData['min_vigencia']) $currentData['min_vigencia'] = $vigencia;
                    if ($vigencia > $currentData['max_vigencia']) $currentData['max_vigencia'] = $vigencia;
                    
                    $currentData['sum_predial'] += (float)$row[9];
                    $currentData['sum_predial_descuento'] += (float)$row[10];
                    $currentData['sum_bomberil'] += (float)$row[11];
                    $currentData['sum_ambiental'] += (float)$row[12];
                    $currentData['sum_predial_intereses'] += (float)$row[16];
                    $currentData['sum_predial_descuento_intereses'] += (float)$row[17];
                    $currentData['sum_bomberil_intereses'] += (float)$row[18];
                    $currentData['sum_bomberil_descuento_intereses'] += (float)$row[19];
                    $currentData['sum_ambiental_intereses'] += (float)$row[20];
                    $currentData['sum_ambiental_descuento_intereses'] += (float)$row[21];
                    $currentData['sum_descuento_intereses'] += (float)$row[22];
                    $currentData['sum_total_intereses'] += (float)$row[23];
                    $currentData['sum_total_liquidacion'] += (float)$row[14];
                }
            }

            if ($currentData !== null) {
                yield $this->formatRow($currentData);
            }

            fclose($handle);
        }
    }

    private function formatRow($data)
    {
        return [
            $data['cedula_catastral'],
            $data['matricula_inmobiliaria'],
            $data['documento'],
            $data['nombre'],
            $data['direccion'],
            $data['min_vigencia'],
            $data['max_vigencia'],
            $data['sum_predial'],
            $data['sum_predial_descuento'],
            $data['sum_bomberil'],
            $data['sum_ambiental'],
            $data['sum_predial_intereses'],
            $data['sum_predial_descuento_intereses'],
            $data['sum_bomberil_intereses'],
            $data['sum_bomberil_descuento_intereses'],
            $data['sum_ambiental_intereses'],
            $data['sum_ambiental_descuento_intereses'],
            $data['sum_descuento_intereses'],
            $data['sum_total_intereses'],
            $data['sum_total_liquidacion'],
        ];
    }

    public function columnFormats(): array
    {
        return [
            'H' => '"$ "#,##0_-', // sum_predial
            'I' => '"$ "#,##0_-', // sum_predial_descuento
            'J' => '"$ "#,##0_-', // sum_bomberil
            'K' => '"$ "#,##0_-', // sum_ambiental
            'L' => '"$ "#,##0_-', // sum_predial_intereses
            'M' => '"$ "#,##0_-', // sum_predial_descuento_intereses
            'N' => '"$ "#,##0_-', // sum_bomberil_intereses
            'O' => '"$ "#,##0_-', // sum_bomberil_descuento_intereses
            'P' => '"$ "#,##0_-', // sum_ambiental_intereses
            'Q' => '"$ "#,##0_-', // sum_ambiental_descuento_intereses
            'R' => '"$ "#,##0_-', // sum_descuento_intereses
            'S' => '"$ "#,##0_-', // sum_total_intereses
            'T' => '"$ "#,##0_-', // sum_total_liquidacion
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['argb' => Color::COLOR_WHITE]
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'color' => ['argb' => 'FF374151']
                ]
            ],
        ];
    }
}
