<?php

namespace App\Http\Controllers\Tesoreria;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Tesoreria\FacturaPersuasiva;
use App\Models\Tesoreria\Predio;
use Illuminate\Support\Facades\Auth;
use Illuminate\Auth\UnauthorizedException;
use Barryvdh\DomPDF\Facade\Pdf;


class FacturaPersuasivaController extends Controller
{
    /**
     * Search for resources.
     */
    public function search(Request $request)
    {
        return inertia('FacturaPersuasivas/Search', [
            'predios' => Predio::search($request->input('searchQuery'), false)
        ]);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return inertia('FacturaPersuasivas/Index', [
            'facturasPersuasivas' => FacturaPersuasiva::withTrashed()->orderByDesc('id')->get()->map(function ($facturaPersuasiva) {
                $total_liquidacion = array_reduce(array_values(array_filter($facturaPersuasiva->data['liquidacion']['vigencias'], function($v) {
                    return $v['selected'] ?? $v['isSelected'] ?? false;
                })), function($a, $v) {
                    return $a + $v['total_liquidacion'];
                }, 0);

                return [
                    'id' => $facturaPersuasiva->id,
                    'created_at' => $facturaPersuasiva->created_at,
                    'codigo_catastro' => $facturaPersuasiva->data['codigo_catastro'],
                    'contribuyente' => $facturaPersuasiva->data['documento'] . ' - ' . $facturaPersuasiva->data['nombre_propietario'],
                    'total_liquidacion' => $total_liquidacion,
                    'state' => ! $facturaPersuasiva->trashed(),
                    'fecha_factura' => $facturaPersuasiva->fecha_factura,
                ];
            })
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        return inertia('FacturaPersuasivas/Create', [
            'predio' => Predio::show($request->input('predio'), false)
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $data = $request->validate(['data' => 'required|array'])['data'];

        $facturaPersuasiva = FacturaPersuasiva::create([
            'data' => $data,
            'ip' => $request->ip(),
            'fecha_factura' => $request->input('fecha_factura'),
            'user_id' => auth()->id()
        ]);

        return response()->json(['id' => $facturaPersuasiva->id]);
    }

    /**
     * Display the specified resource.
     */
    public function show(FacturaPersuasiva $facturasPersuasiva)
    {
        if (($facturasPersuasiva->data['private'] ?? false) && ! Auth::check()) {
            throw new UnauthorizedException();
        }

        $DB = tenant()->financieroDB();
        $configBasica = $DB->table('configbasica')->where('estado', 'S')->first();
        $tesoParametros = $DB->table('tesoparametros')->where('estado', 'S')->first();
        
        return Pdf::loadView('pdf.factura_persuasiva', [
            'facturaPersuasiva' => (object) [
                'id' => $facturasPersuasiva->id,
                'ip' => $facturasPersuasiva->ip,
                'data' => $facturasPersuasiva->data,
                'fecha_factura' => $facturasPersuasiva->fecha_factura,
                'created_at' => $facturasPersuasiva->created_at,
                'state' => ! $facturasPersuasiva->trashed()
            ],
            'configBasica' => $configBasica,
            'tesoParametros' => $tesoParametros
        ])->stream($facturasPersuasiva->id . '_' . now()->format('YmdHis') . '_factura-persuasiva.pdf');
    }

    /**
     * Download the specified resource as Word Document.
     */
    public function word(FacturaPersuasiva $facturasPersuasiva)
    {
        if (($facturasPersuasiva->data['private'] ?? false) && ! Auth::check()) {
            throw new UnauthorizedException();
        }

        $DB = tenant()->financieroDB();
        $configBasica = $DB->table('configbasica')->where('estado', 'S')->first();
        $tesoParametros = $DB->table('tesoparametros')->where('estado', 'S')->first();
        
        $html = view('pdf.factura_persuasiva', [
            'facturaPersuasiva' => (object) [
                'id' => $facturasPersuasiva->id,
                'ip' => $facturasPersuasiva->ip,
                'data' => $facturasPersuasiva->data,
                'fecha_factura' => $facturasPersuasiva->fecha_factura,
                'created_at' => $facturasPersuasiva->created_at,
            'state' => ! $facturasPersuasiva->trashed()
        ],
        'configBasica' => $configBasica,
        'tesoParametros' => $tesoParametros,
        'isWord' => true
    ])->render();

        $filename = $facturasPersuasiva->id . '_' . now()->format('YmdHis') . '_factura-persuasiva.doc';

        return response($html)
            ->header('Content-Type', 'application/msword')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(FacturaPersuasiva $facturasPersuasiva)
    {
        $facturasPersuasiva->forceDelete();
        return back();
    }
}
