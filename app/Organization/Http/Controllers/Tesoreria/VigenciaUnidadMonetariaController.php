<?php

namespace App\Organization\Http\Controllers\Tesoreria;

use App\Organization\Models\Tesoreria\VigenciaUnidadMonetaria;
use App\Http\Controllers\Controller;
use App\Organization\Http\Requests\Tesoreria\StoreVigenciaUnidadMonetariaRequest;
use App\Organization\Http\Requests\Tesoreria\UpdateVigenciaUnidadMonetariaRequest;
use App\Organization\Models\Tesoreria\UnidadMonetaria;

class VigenciaUnidadMonetariaController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return inertia('Parametros/VigenciaUnidadMonetarias/Index', [
            'vigenciaUnidadMonetarias' => VigenciaUnidadMonetaria::withTrashed()->where('valor', '<>', 1)->get()->map(function ($vigenciaUnidadMonetaria) {
                return [
                    'id' => $vigenciaUnidadMonetaria->id,
                    'vigencia' => $vigenciaUnidadMonetaria->vigencia,
                    'unidadMonetaria' => [
                        'id' => $vigenciaUnidadMonetaria->unidad_monetaria->id,
                        'nombre' => $vigenciaUnidadMonetaria->unidad_monetaria->nombre
                    ],
                    'valor' => $vigenciaUnidadMonetaria->valor,
                    'state' => !$vigenciaUnidadMonetaria->trashed()
                ];
            })
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return inertia('Parametros/VigenciaUnidadMonetarias/Create', [
            'unidadMonetarias' => UnidadMonetaria::all()->map(function ($unidadMonetaria) {
                return [
                    'id' => $unidadMonetaria->id,
                    'nombre' => $unidadMonetaria->nombre
                ];
            })
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreVigenciaUnidadMonetariaRequest $request)
    {
        VigenciaUnidadMonetaria::create(array_merge(
            $request->validated(),
            ['user_id' => $request->user()->id]
        ));

        return to_route('vigencia_unidad_monetarias.index');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(VigenciaUnidadMonetaria $vigenciaUnidadMonetaria)
    {
        return inertia('Parametros/VigenciaUnidadMonetarias/Edit', [
            'vigenciaUnidadMonetaria' => [
                'id' => $vigenciaUnidadMonetaria->id,
                'vigencia' => $vigenciaUnidadMonetaria->vigencia,
                'unidad_monetaria_id' => $vigenciaUnidadMonetaria->unidad_monetaria->id,
                'valor' => $vigenciaUnidadMonetaria->valor
            ],
            'unidadMonetarias' => UnidadMonetaria::all()->map(function ($unidadMonetaria) {
                return [
                    'id' => $unidadMonetaria->id,
                    'nombre' => $unidadMonetaria->nombre
                ];
            })
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateVigenciaUnidadMonetariaRequest $request, VigenciaUnidadMonetaria $vigenciaUnidadMonetaria)
    {
        // If the request has the 'toggle' key, we will toggle the vigencia unidad monetaria.
        if ($request->safe()->has('toggle')) {
            if ($vigenciaUnidadMonetaria->trashed()) {
                $vigenciaUnidadMonetaria->restore();
            } else {
                $vigenciaUnidadMonetaria->delete();
            }

            return;
        }

        $vigenciaUnidadMonetaria->update(array_merge(
            $request->validated(),
            ['user_id' => $request->user()->id]
        ));

        return to_route('vigencia_unidad_monetarias.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(VigenciaUnidadMonetaria $vigenciaUnidadMonetaria)
    {
        $vigenciaUnidadMonetaria->forceDelete();

        return to_route('vigencia_unidad_monetarias.index');
    }
}
