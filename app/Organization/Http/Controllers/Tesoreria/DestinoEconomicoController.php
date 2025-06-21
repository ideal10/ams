<?php

namespace App\Organization\Http\Controllers\Tesoreria;

use App\Organization\Models\Tesoreria\DestinoEconomico;
use App\Organization\Http\Controllers\Controller;
use App\Organization\Http\Requests\Tesoreria\StoreDestinoEconomicoRequest;
use App\Organization\Http\Requests\Tesoreria\UpdateDestinoEconomicoRequest;
use App\Organization\Models\Tesoreria\CodigoDestinoEconomico;

class DestinoEconomicoController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return inertia('Parametros/DestinoEconomicos/Index', [
            'destinoEconomicos' => DestinoEconomico::withTrashed()->get()->map(function ($destino_economico) {
                return [
                    'id' => $destino_economico->id,
                    'nombre' => $destino_economico->nombre,
                    'codigo_destino_economicos' => $destino_economico->codigo_destino_economicos,
                    'state' => !$destino_economico->trashed()
                ];
            })
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return inertia('Parametros/DestinoEconomicos/Create', [
            'codigoDestinoEconomicos' => CodigoDestinoEconomico::where('destino_economico_id', null)->get()->map(function ($codigo_destino_economico) {
                return [
                    'id' => $codigo_destino_economico->id,
                    'codigo' => $codigo_destino_economico->codigo
                ];
            })
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreDestinoEconomicoRequest $request)
    {
        $destinoEconomico = DestinoEconomico::create(array_merge(
            $request->safe()->except('codigo_destino_economicos'),
            ['user_id' => $request->user()->id]
        ));

        // Assign all the codigo destino economico to the destino economico.
        CodigoDestinoEconomico::whereIn('id', $request->validated()['codigo_destino_economicos'])
            ->update(['destino_economico_id' => $destinoEconomico->id]);

        return to_route('destino_economicos.index');
    }

    /**
     * Display the specified resource.
     */
    public function show(DestinoEconomico $destinoEconomico)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(DestinoEconomico $destinoEconomico)
    {
        return inertia('Parametros/DestinoEconomicos/Edit', [
            'destinoEconomico' => [
                'id' => $destinoEconomico->id,
                'nombre' => $destinoEconomico->nombre
            ],
            'codigoDestinoEconomicos' => CodigoDestinoEconomico::
                where('destino_economico_id', $destinoEconomico->id)
                ->orWhere('destino_economico_id', null)
                ->get()
                ->map(function ($codigo_destino_economico) {
                    return [
                        'id' => $codigo_destino_economico->id,
                        'codigo' => $codigo_destino_economico->codigo,
                        'selected' => $codigo_destino_economico->destino_economico_id !== null,
                    ];
                })
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateDestinoEconomicoRequest $request, DestinoEconomico $destinoEconomico)
    {
        if ($request->safe()->has('toggle')) {
            if ($destinoEconomico->trashed()) {
                $destinoEconomico->restore();
            } else {
                $destinoEconomico->delete();
            }

            return;
        }

        $destinoEconomico->update(array_merge(
            $request->safe()->except('codigo_destino_economicos'),
            ['user_id' => $request->user()->id]
        ));

        // Assign all the new codigo destino economico to the destino economico.
        // And remove the ones that were deselected.

        $codigo_destino_economicos = $request->validated()['codigo_destino_economicos'];
        foreach ($codigo_destino_economicos as $codigo) {
            CodigoDestinoEconomico::where('id', $codigo['id'])
                ->update([
                    'destino_economico_id' =>
                        $codigo['selected'] ? $destinoEconomico->id : null
                ]);
        }

        return to_route('destino_economicos.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(DestinoEconomico $destinoEconomico)
    {
        CodigoDestinoEconomico::where('destino_economico_id', $destinoEconomico->id)
            ->update(['destino_economico_id' => null]);
        $destinoEconomico->forceDelete();

        return to_route('destino_economicos.index');
    }
}
