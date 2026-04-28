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

class CarteraPredialExport implements FromGenerator, WithHeadings, WithStyles, WithColumnFormatting, ShouldAutoSize
{
    use Exportable;

    private $carteraPredial;

    public function __construct(CarteraPredial $carteraPredial)
    {
        $this->carteraPredial = $carteraPredial;
    }

    public function headings(): array
    {
        $file = Storage::path($this->carteraPredial->path);
        if (($handle = fopen($file, "r")) !== FALSE) {
            $headings = fgetcsv($handle, 0, ",");
            fclose($handle);
            
            // Format headings nicely
            return array_map(function($heading) {
                return ucwords(str_replace('_', ' ', $heading));
            }, $headings);
        }
        return [];
    }

    public function generator(): \Generator
    {
        $file = Storage::path($this->carteraPredial->path);
        if (($handle = fopen($file, "r")) !== FALSE) {
            fgetcsv($handle, 0, ","); // skip headings
            while (($row = fgetcsv($handle, 0, ",")) !== FALSE) {
                // Cast numeric columns so Excel treats them as numbers
                for ($i = 7; $i <= 23; $i++) {
                    if (isset($row[$i])) {
                        $row[$i] = (float) $row[$i];
                    }
                }
                // Also cast vigencia (index 6)
                if (isset($row[6])) {
                    $row[6] = (int) $row[6];
                }
                // dias_mora (index 15)
                if (isset($row[15])) {
                    $row[15] = (int) $row[15];
                }
                yield $row;
            }
            fclose($handle);
        }
    }

    public function columnFormats(): array
    {
        return [
            'H' => '"$ "#,##0.00_-', // valor_avaluo
            'I' => '#,##0.00_-', // tasa_por_mil
            'J' => '"$ "#,##0_-', // predial
            'K' => '"$ "#,##0_-', // predial_descuento
            'L' => '"$ "#,##0_-', // bomberil
            'M' => '"$ "#,##0_-', // ambiental
            'N' => '"$ "#,##0_-', // alumbrado
            'O' => '"$ "#,##0_-', // total_liquidacion
            // P is dias_mora
            'Q' => '"$ "#,##0_-', // predial_intereses
            'R' => '"$ "#,##0_-', // predial_descuento_intereses
            'S' => '"$ "#,##0_-', // bomberil_intereses
            'T' => '"$ "#,##0_-', // bomberil_descuento_intereses
            'U' => '"$ "#,##0_-', // ambiental_intereses
            'V' => '"$ "#,##0_-', // ambiental_descuento_intereses
            'W' => '"$ "#,##0_-', // descuento_intereses
            'X' => '"$ "#,##0_-', // total_intereses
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
