<?php
/*
namespace App\Organization\Exports\Treasury;

use App\Organization\Models\Treasury\EstadoCuenta;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class EstadoCuentasExport implements FromQuery, WithColumnFormatting, WithMapping, WithHeadings
{
    use Exportable;

    public function query()
    {
        return EstadoCuenta::query()->with('user');
    }

    public function map($estado_cuenta): array
    {
        return [
            $estado_cuenta->id,
            Date::dateTimeToExcel($estado_cuenta->created_at),
            $estado_cuenta->data['codigo_catastro'],
            $estado_cuenta->data['documento'] . ' - ' . $estado_cuenta->data['nombre_propietario'],
            $estado_cuenta->data['direccion'],
            $estado_cuenta->data['totales']['liquidacion'],
            Date::dateTimeToExcel($estado_cuenta->updated_at),
            $estado_cuenta->ip,
            $estado_cuenta->user?->name ?? '',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => 'General',
            'B' => NumberFormat::FORMAT_DATE_DATETIME,
            'C' => 'General',
            'D' => 'General',
            'E' => 'General',
            'F' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'G' => NumberFormat::FORMAT_DATE_DATETIME,
            'H' => 'General',
            'I' => 'General',
        ];
    }

    public function headings(): array
    {
        return [
            'ID',
            'Fecha de creación',
            'Código de catastro',
            'Contribuyente',
            'Dirección',
            'Total',
            'Fecha de actualización',
            'IP',
            'Usuario',
        ];
    }
}
*/
