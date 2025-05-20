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
        try {
            $DB = tenant()->financieroDB();
            
            // 1. Configuración básica con verificación
            $configBasica = $DB->table('configbasica')->where('estado', 'S')->first();
            $tesoParametros = $DB->table('tesoparametros')->where('estado', 'S')->first();
            
            if (!$configBasica || !$tesoParametros) {
                throw new \Exception("Configuración básica no encontrada");
            }

            // 2. Obtener resoluciones con eager loading para optimizar
            $resoluciones = FacturasMasivas::with(['predioInfo' => function($query) {
                                $query->latest();
                            }])
                            ->take(150)
                            ->get();

            if ($resoluciones->isEmpty()) {
                throw new \Exception("No se encontraron resoluciones");
            }

            // 3. Preparar datos para la vista
            $datosVista = [
                'resoluciones' => $resoluciones->map(function($item) {
                    return [
                        // Datos de la factura
                        'id' => $item->id,
                        'resolucion' => $item->resolucion,
                        'predio_id' => $item->predio_id,
                        'cedula_catastral' => $item->cedula_catastral,
                        'direccion' => $item->direccion,
                        'documento' => $item->documento,
                        'nombre_propietario' => $item->nombre_propietario,
                        'vigencia' => $item->vigencia,
                        'valor_avaluo' => $item->valor_avaluo,
                        'tasa_por_mil' => $item->tasa_por_mil,
                        'predial' => $item->predial,
                        'bomberil' => $item->bomberil,
                        'total_liquidacion' => $item->total_liquidacion,
                        
                        // Datos del predio
                        'infoPredio' => $item->predioInfo ? [
                            'hectareas' => $item->predioInfo->hectareas,
                            'metros_cuadrados' => $item->predioInfo->metros_cuadrados,
                            'area_construida' => $item->predioInfo->area_construida
                        ] : null
                    ];
                })->toArray(),
                'configBasica' => $configBasica,
                'tesoParametros' => $tesoParametros
            ];

            // 4. Generar PDF con configuración optimizada
            $pdf = Pdf::loadView('pdf.factura_predial_masiva_todos', $datosVista)
                    ->setPaper('letter', 'portrait')
                    ->setOption('isPhpEnabled', true)
                    ->setOption('isRemoteEnabled', true);

            // 5. Retornar el stream con headers adecuados
            return $pdf->stream('facturas_'.now()->format('Ymd_His').'.pdf');

        } catch (\Exception $e) {
           /*  \Log::error("Error generando PDF: ".$e->getMessage()); */
            return back()->with('error', 'Error al generar el PDF: '.$e->getMessage());
        }
    }
}
