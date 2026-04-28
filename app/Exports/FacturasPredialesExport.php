<?php

namespace App\Exports;

use App\Models\Tesoreria\FacturaPredial;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Color;

class FacturasPredialesExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithColumnFormatting, ShouldAutoSize
{
    public function collection()
    {
        return FacturaPredial::withTrashed()->orderByDesc('id')->get();
    }

    public function headings(): array
    {
        return [
            'Id',
            'Fecha de Elaboración',
            'Código Catastro',
            'Contribuyente',
            'Predial',
            'Intereses',
            'Bomberil',
            'Ambiental',
            'Alumbrado',
            'Descuento Intereses',
            'Incentivos',
            'Total',
            'Pague Hasta',
            'Factura Pagada',
            'Estado',
        ];
    }

    public function map($facturaPredial): array
    {
        $vigencias = array_values(array_filter($facturaPredial->data['liquidacion']['vigencias'] ?? [], function($v) {
            return $v['selected'] ?? $v['isSelected'] ?? false;
        }));

        $predial = array_reduce($vigencias, fn($a, $v) => $a + ($v['predial'] + $v['predial_descuento'] ?? 0), 0);
        
        // Sumamos todos los intereses
        $intereses = array_reduce($vigencias, fn($a, $v) => $a + ($v['predial_intereses'] ?? 0) + ($v['bomberil_intereses'] ?? 0) + ($v['ambiental_intereses'] ?? 0), 0);
        
        $bomberil = array_reduce($vigencias, fn($a, $v) => $a + ($v['bomberil'] ?? 0), 0);
        
        $ambiental = array_reduce($vigencias, fn($a, $v) => $a + ($v['ambiental'] ?? 0), 0);
        
        $alumbrado = array_reduce($vigencias, fn($a, $v) => $a + ($v['alumbrado'] ?? 0), 0);

        $descuento_intereses = array_reduce($vigencias, fn($a, $v) => $a + ($v['predial_descuento_intereses'] ?? 0), 0);
        
        $incentivos = array_reduce($vigencias, fn($a, $v) => $a + ($v['predial_descuento'] ?? 0), 0);
        
        $total_liquidacion = array_reduce($vigencias, fn($a, $v) => $a + ($v['total_liquidacion'] ?? 0), 0);

        return [
            $facturaPredial->id,
            $facturaPredial->created_at ? $facturaPredial->created_at->format('Y-m-d H:i:s') : '',
            $facturaPredial->data['codigo_catastro'] ?? '',
            ($facturaPredial->data['documento'] ?? '') . ' - ' . ($facturaPredial->data['nombre_propietario'] ?? ''),
            $predial,
            $intereses,
            $bomberil,
            $ambiental,
            $alumbrado,
            $descuento_intereses,
            $incentivos,
            $total_liquidacion,
            $facturaPredial->data['pague_hasta'] ?? '',
            ($facturaPredial->data['factura_pagada'] ?? false) ? 'Sí' : 'No',
            $facturaPredial->trashed() ? 'Anulado' : 'Activo'
        ];
    }

    public function columnFormats(): array
    {
        return [
            'E' => '"$ "#,##0_-', // Predial
            'F' => '"$ "#,##0_-', // Intereses
            'G' => '"$ "#,##0_-', // Bomberil
            'H' => '"$ "#,##0_-', // Ambiental
            'I' => '"$ "#,##0_-', // Alumbrado
            'J' => '"$ "#,##0_-', // Descuento Intereses
            'K' => '"$ "#,##0_-', // Incentivos
            'L' => '"$ "#,##0_-', // Total
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            // Damos formato a la fila 1 (Cabeceras)
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['argb' => Color::COLOR_WHITE]
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'color' => ['argb' => 'FF374151'] // Gris oscuro para destacar la cabecera
                ]
            ],
        ];
    }
}
