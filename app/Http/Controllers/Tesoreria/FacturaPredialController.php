<?php

namespace App\Http\Controllers\Tesoreria;

use App\Helpers\Tesoreria\OldLiquidacion;
use App\Http\Controllers\Controller;
use App\Models\Tesoreria\FacturaPredial;
use App\Models\Tesoreria\Predio;
use App\Exports\FacturasPredialesExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\UnauthorizedException;
use Maatwebsite\Excel\Facades\Excel;

class FacturaPredialController extends Controller
{
    public function export()
    {
        return Excel::download(new FacturasPredialesExport, 'facturas_prediales.xlsx');
    }
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = $request->input('searchQuery') ?? $request->input('search');
        $perPage = (int) $request->input('per_page', 10);
        if ($perPage <= 0 || $perPage > 100) {
            $perPage = 10;
        }

        $query = FacturaPredial::withTrashed()->orderByDesc('id');

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhere('data->codigo_catastro', 'like', "%{$search}%")
                    ->orWhere('data->documento', 'like', "%{$search}%")
                    ->orWhere('data->nombre_propietario', 'like', "%{$search}%")
                    ->orWhere('data->direccion', 'like', "%{$search}%");
            });
        }

        $facturaPredials = $query->paginate($perPage)
            ->withQueryString()
            ->through(function ($facturaPredial) {
                $total_liquidacion = array_reduce(array_values(array_filter($facturaPredial->data['liquidacion']['vigencias'] ?? [], function($v) {
                    return $v['selected'] ?? $v['isSelected'] ?? false;
                })), function($a, $v) {
                    return $a + ($v['total_liquidacion'] ?? 0);
                }, 0);

                return [
                    'id' => $facturaPredial->id,
                    'created_at' => $facturaPredial->created_at,
                    'codigo_catastro' => $facturaPredial->data['codigo_catastro'] ?? '',
                    'contribuyente' => ($facturaPredial->data['documento'] ?? '') . ' - ' . ($facturaPredial->data['nombre_propietario'] ?? ''),
                    'total_liquidacion' => $total_liquidacion,
                    'pague_hasta' => $facturaPredial->data['pague_hasta'] ?? null,
                    'factura_pagada' => $facturaPredial->data['factura_pagada'] ?? false,
                    'state' => ! $facturaPredial->trashed()
                ];
            });

        return inertia('FacturaPredials/Index', [
            'facturaPredials' => $facturaPredials,
            'filters' => [
                'searchQuery' => $search,
                'per_page' => $perPage
            ]
        ]);
    }

    public function search(Request $request)
    {
        return inertia('FacturaPredials/Search', [
            'predios' => Predio::search($request->input('searchQuery'), false)
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        return inertia('FacturaPredials/Create', [
            'predio' => Predio::show($request->input('predio'), false)
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $data = $request->validate(['data' => 'required|array'])['data'];

        //consultar si ya existe una factura predial no pagada para el mismo predio, si existe retornar un error
        /* foreach ($data['liquidacion']['vigencias'] as $vigencia) {
            if (($vigencia['selected'] ?? $vigencia['isSelected'] ?? false) && isset($vigencia['total_liquidacion']) && $vigencia['total_liquidacion'] > 0) {
                $existingFacturaPredial = FacturaPredial::where('data->codigo_catastro', $data['codigo_catastro'])
                    ->where('data->vigencias', $data['liquidacion']['vigencias'])
                    ->where('data->factura_pagada', false)
                    ->whereNull('deleted_at')
                    ->first();

                if ($existingFacturaPredial) {
                    return response()->json([
                        'message' => 'Ya existe una factura predial no pagada para el mismo predio'
                    ]);
                }
            }
        } */
        $existingFacturaPredial = FacturaPredial::where('data->codigo_catastro', $data['codigo_catastro'])
            /* ->where('data->vigencias', $data['liquidacion']['vigencias']) */
            ->where('data->factura_pagada', false)
            ->whereNull('deleted_at')
            ->first();

        if($existingFacturaPredial){
            return response()->json([
                'errorMessage' => 'Ya existe una factura predial no pagada para el mismo predio'
            ]);
        }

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
            'user_id' => $request->user()?->id
        ]);

        return response()->json(['id' => $facturaPredial->id]);
    }

    /**
     * Display the specified resource.
     */
    public function show(FacturaPredial $facturaPredial)
    {
        if (($facturaPredial->data['private'] ?? false) && ! Auth::check()) {
            throw new UnauthorizedException();
        }

        return Pdf::loadView('pdf.factura_predial', [
            'facturaPredial' => (object) [
                'id' => $facturaPredial->id,
                'ip' => $facturaPredial->ip,
                'data' => $facturaPredial->data,
                'created_at' => $facturaPredial->created_at,
                'state' => ! $facturaPredial->trashed()
            ]
        ])->stream($facturaPredial->id . '_' . now()->format('YmdHis') . '_factura-de-pago.pdf');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(FacturaPredial $facturaPredial)
    {
        if (! ($facturaPredial->data['factura_pagada'] || $facturaPredial->trashed())) {
            $facturaPredial->delete();
            OldLiquidacion::updateStatusCancel($facturaPredial);
        }

        return back();
    }
}
