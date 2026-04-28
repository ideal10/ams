<?php

namespace App\Http\Controllers\Tesoreria;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Models\Tesoreria\CarteraPredial;
use App\Jobs\Tesoreria\GenerateCarteraPredial;

class CarteraPredialController extends Controller
{
    public function index()
    {
        return inertia('Tesoreria/CarteraPredials/Index', ['carteraPredials' => CarteraPredial::orderBy('created_at', 'desc')->get()]);
    }

    public function create()
    {
        return inertia('Tesoreria/CarteraPredials/Create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'min_deuda' => ['required', 'numeric', 'gte:0'],
            'rurales' => ['required', 'boolean', 'accepted_if:urbanos,false'],
            'urbanos' => ['required', 'boolean', 'accepted_if:rurales,false']
        ]);

        $carteraPredial = CarteraPredial::create($data);

        if ($carteraPredial !== null) {
            GenerateCarteraPredial::dispatch($carteraPredial);
        }

        return to_route('tesoreria.cartera_predials.show', $carteraPredial->id);
    }

    public function show(CarteraPredial $carteraPredial)
    {
        return inertia('Tesoreria/CarteraPredials/Show', ['carteraPredial' => $carteraPredial->toArray()]);
    }

    public function csv(CarteraPredial $carteraPredial)
    {
        return Storage::download($carteraPredial->path);
    }

    public function excel(CarteraPredial $carteraPredial)
    {
        $filename = str_replace('.csv', '.xlsx', basename($carteraPredial->path));
        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\CarteraPredialExport($carteraPredial), $filename);
    }

    public function excelResumen(CarteraPredial $carteraPredial)
    {
        $filename = str_replace('.csv', '_resumen.xlsx', basename($carteraPredial->path));
        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\CarteraPredialResumenExport($carteraPredial), $filename);
    }
}
