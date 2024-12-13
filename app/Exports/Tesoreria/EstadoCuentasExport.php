<?php

namespace App\Exports\Tesoreria;

use App\Models\EstadoCuenta;
use Maatwebsite\Excel\Concerns\FromCollection;

class EstadoCuentasExport implements FromCollection
{
    public function collection()
    {
        return EstadoCuenta::all()->except(['data']);
    }
}
