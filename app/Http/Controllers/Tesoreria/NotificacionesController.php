<?php

namespace App\Http\Controllers\Tesoreria;

use App\Http\Controllers\Controller;
use App\Models\Tesoreria\FacturasMasivas;
use App\Models\Tesoreria\PredioInformacion;
use Illuminate\Http\Request;

use Barryvdh\DomPDF\Facade\Pdf;

use Illuminate\Support\Facades\DB;

class NotificacionesController extends Controller
{

    public function buscar(Request $request ) {

        $resoluciones = FacturasMasivas::select('resolucion', 'direccion', 'documento', 'nombre_propietario', 'cedula_catastral', 'fecha_factura')->where(DB::raw("CONCAT(resolucion, direccion, documento, nombre_propietario, cedula_catastral)"), 'LIKE', "%{$request->search}%")
                                            ->groupBy('resolucion', 'direccion', 'documento', 'nombre_propietario', 'cedula_catastral', 'fecha_factura')
                                            ->take(3)
                                            ->get();

        return response()->json(['resoluciones' => $resoluciones]);
    }

    public function pdfRes(Request $request ) {

        $resolucion = FacturasMasivas::where('resolucion', $request->resolucion)->get();
        $configBasica = DB::table('configbasica')->where('estado', 'S')->first();

        $tesoParametros = DB::table('tesoparametros')->where('estado', 'S')->first();

        //informacion del predio

        $infoPredio = PredioInformacion::where('predio_id', $resolucion[0]->predio_id)
                                        ->where('cancelado', false)
                                        ->orderByDesc('created_at')
                                        ->first();

        return Pdf::loadView('pdf.factura_predial_masiva', [
            'resolucion' => $resolucion->toArray(),
            'configBasica' => $configBasica,
            'infoPredio' => $infoPredio,
            'tesoParametros' => $tesoParametros
        ])->stream(4 . '_' . now()->format('YmdHis') . '_factura-de-pago.pdf');
        //dd($request->resolucion);
    }
}
