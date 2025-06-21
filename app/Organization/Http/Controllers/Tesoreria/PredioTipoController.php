<?php

namespace App\Organization\Http\Controllers\Tesoreria;

use App\Organization\Models\Tesoreria\PredioTipo;
use App\Http\Controllers\Controller;
use App\Organization\Http\Requests\Tesoreria\StorePredioTipoRequest;
use App\Organization\Http\Requests\Tesoreria\UpdatePredioTipoRequest;

class PredioTipoController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return inertia('Parametros/PredioTipos/Index', [
            'predioTipos' => PredioTipo::withTrashed()->get()->map(function ($predioTipo) {
                return [
                    'id' => $predioTipo->id,
                    'nombre' => $predioTipo->nombre,
                    'codigo' => $predioTipo->codigo,
                    'state' => !$predioTipo->trashed()
                ];
            })
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return inertia('Parametros/PredioTipos/Create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StorePredioTipoRequest $request)
    {
        PredioTipo::create($request->validated());

        return to_route('predio_tipos.index');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(PredioTipo $predioTipo)
    {
        return inertia('Parametros/PredioTipos/Edit', [
            'predioTipo' => [
                'id' => $predioTipo->id,
                'nombre' => $predioTipo->nombre,
                'codigo' => $predioTipo->codigo,
            ]
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePredioTipoRequest $request, PredioTipo $predioTipo)
    {
        if ($request->safe()->has('toggle')) {
            if ($predioTipo->trashed()) {
                $predioTipo->restore();
            } else {
                $predioTipo->delete();
            }

            return;
        }

        $predioTipo->update($request->validated());

        return to_route('predio_tipos.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(PredioTipo $predioTipo)
    {
        $predioTipo->forceDelete();

        return to_route('predio_tipos.index');
    }
}
