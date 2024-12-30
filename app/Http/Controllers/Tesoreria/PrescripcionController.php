<?php

namespace App\Http\Controllers\Tesoreria;

use App\Helpers\Tesoreria\OldLiquidacion;
use App\Http\Controllers\Controller;
use App\Models\Tesoreria\FacturaPredial;
use App\Models\Tesoreria\Predio;
use App\Models\Tesoreria\Prescripcion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PrescripcionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return inertia('Prescripcions/Index', [
            'prescripcions' => Prescripcion::withTrashed()->orderBy('id', 'desc')->get()->map(function ($prescripcion) {
                return [
                    'id' => $prescripcion->id,
                    'created_at' => $prescripcion->created_at,
                    'codigo_catastro' => $prescripcion->facturaPredial->data['codigo_catastro'],
                    'contribuyente' => $prescripcion->facturaPredial->data['documento'] . ' - ' . $prescripcion->facturaPredial->data['nombre_propietario'],
                    'resolucion' => $prescripcion->resolucion,
                    'fecha' => $prescripcion->fecha,
                    'canDelete' => false,
                    'state' => ! $prescripcion->trashed()
                ];

            })
        ]);
    }

    public function search(Request $request)
    {
        return inertia('Prescripcions/Search', [
            'predios' => Predio::search($request->input('searchQuery'), false)
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        $predio = Predio::find($request->input('predio'));
        $predio_show = Predio::show($predio, false);

        //$vigMaxVigencia = max($predio_show['liquidacion']['vigencias']);

        return inertia('Prescripcions/Create', [
            'predio' => $predio_show,
            'propietarios' => $predio->propietarios()
                ->select(['orden', 'id', 'documento', 'nombre_propietario'])
                ->distinct()
                ->where('orden', $predio_show['orden'])
                /* ->whereYear('created_at', $vigMaxVigencia) */
                ->orderByDesc('created_at')
                ->get()->map(function ($propietario) {
                    return [
                        'orden' => $propietario->orden,
                        'id' => $propietario->id,
                        'documento' => $propietario->documento,
                        'nombre_propietario' => $propietario->nombre_propietario
                    ];
                })
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $input = $request->validate([
            'resolucion' => ['required', 'string'],
            'fecha' => ['required', 'date'],
            'data' => ['required', 'array']
        ]);
        $data = $input['data'];

        $data['pague_hasta'] = FacturaPredial::getPagueHasta(collect($data['liquidacion']['vigencias']));

        $old_liquidacion_id = OldLiquidacion::save($data['liquidacion'], $request->user()?->name ?? 'Usuario Publico');

        $facturaPredial = FacturaPredial::create([
            'id' => $old_liquidacion_id,
            'ip' => $request->ip(),
            'data' => array_merge($data, [
                'barcode' => FacturaPredial::generateBarcode(
                    $old_liquidacion_id,
                    $data['totales']['liquidacion'] ?? $data['liquidacion']['total_liquidacion'],
                    $data['pague_hasta']
                )
            ]),
            'user_id' => $request->user()->id
        ]);

        $facturaPredial->pay();

        $prescripcion = Prescripcion::create([
            'ip' => $request->ip(),
            'resolucion' => $input['resolucion'],
            'fecha' => $input['fecha'],
            'factura_predial_id' => $facturaPredial->id,
            'user_id' => $request->user()->id
        ]);

        return response()->json(['id' => $prescripcion->id]);
    }

    /**
     * Display the specified resource.
     */
    public function show(Prescripcion $prescripcion)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Prescripcion $prescripcion)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Prescripcion $prescripcion)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Prescripcion $prescripcion)
    {
        //
    }
}
