<?php

namespace App\Http\Controllers\Tesoreria;

use App\Http\Controllers\Controller;
use App\Models\Tesoreria\FacturasMasivas;
use App\Models\Tesoreria\PredioInformacion;
use Illuminate\Http\Request;
use Illuminate\Container\Attributes\Log;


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

        $DB = tenant()->financieroDB();

        $resolucion = FacturasMasivas::where('resolucion', $request->resolucion)->get();
        $configBasica = $DB->table('configbasica')->where('estado', 'S')->first();

        $tesoParametros = $DB->table('tesoparametros')->where('estado', 'S')->first();

        //informacion del predio

        $infoPredio = PredioInformacion::where('predio_id', $resolucion[0]->predio_id)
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

    public function pdfResMasiva()
    {
        $DB = tenant()->financieroDB();
        $configBasica = $DB->table('configbasica')->where('estado', 'S')->first();
        $tesoParametros = $DB->table('tesoparametros')->where('estado', 'S')->first();
        $batchSize = 200;
        $totalResoluciones = FacturasMasivas::count();
        $totalBatches = ceil($totalResoluciones / $batchSize);

        if (!$configBasica || !$tesoParametros) {
            return back()->with('error', 'Configuración básica no encontrada');
        }

        try {
            // Generar contenido PDF en memoria primero para validación
            $testResolucion = FacturasMasivas::with(['predioInfo' => function($query) {
                $query->latest();
            }])->first();

            if (!$testResolucion) {
                return back()->with('error', 'No se encontraron resoluciones');
            }

            return response()->stream(function() use ($batchSize, $totalBatches, $configBasica, $tesoParametros) {
                for ($i = 0; $i < $totalBatches; $i++) {
                    // Obtener resoluciones con eager loading para infoPredio
                    $resoluciones = FacturasMasivas::with(['infoPredio' => function($query) {
                        $query->orderByDesc('created_at');
                    }])
                    ->skip($i * $batchSize)
                    ->take($batchSize)
                    ->get()
                    ->map(function($resolucion) {
                        // Convertir a array incluyendo la relación
                        $resolucionArray = $resolucion->toArray();
                        $resolucionArray['infoPredio'] = $resolucion->infoPredio ? $resolucion->infoPredio->toArray() : null;
                        return $resolucionArray;
                    });

                    $pdf = Pdf::loadView('pdf.factura_predial_masiva_todos', [
                        'resoluciones' => $resoluciones->toArray(),
                        'configBasica' => $configBasica,
                        'tesoParametros' => $tesoParametros
                        // infoPredio ya está incluido en cada resolución
                    ]);
                    
                    echo $pdf->output();
                    flush();
                    
                    if (connection_aborted()) {
                        break;
                    }
                    
                    // Liberar memoria
                    unset($data, $pdf, $resoluciones);
                    gc_collect_cycles();
                }
            }, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="facturas_stream_'.now()->format('YmdHis').'.pdf"'
            ]);
        } catch (\Exception $e) {
            /* Log::error('Error generando PDF: '.$e->getMessage()); */
            return back()->with('error', 'Error al generar el PDF: '.$e->getMessage());
        }
    }
}
