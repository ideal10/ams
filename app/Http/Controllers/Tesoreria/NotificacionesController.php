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

    public function index() {
        $totalResoluciones = FacturasMasivas::select('resolucion')->orderBy('resolucion', 'desc')->first()->resolucion;
        
        dd($totalResoluciones);
        $resoluciones = FacturasMasivas::select('resolucion', 'direccion', 'documento', 'nombre_propietario', 'cedula_catastral', 'fecha_factura')->groupBy('resolucion', 'direccion', 'documento', 'nombre_propietario', 'cedula_catastral', 'fecha_factura')->take(100)->get();

        return inertia('Public/NotificacionesJuridicas', [
            'resolucionesIndex' => $resoluciones,
            'totalResoluciones' => $totalResoluciones,
        ]);
        /* return inertia('NotificacionesJuridicas/Index'); */
    }

    public function buscar(Request $request ) {

        $resoluciones = FacturasMasivas::select('resolucion', 'direccion', 'documento', 'nombre_propietario', 'cedula_catastral', 'fecha_factura')->where(DB::raw("CONCAT(resolucion, direccion, documento, nombre_propietario, cedula_catastral)"), 'LIKE', "%{$request->search}%")
                                            ->groupBy('resolucion', 'direccion', 'documento', 'nombre_propietario', 'cedula_catastral', 'fecha_factura')
                                            ->take(100)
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
        ])->setPaper('letter', 'portrait')
         ->setOption('isPhpEnabled', true)
         ->setOption('isRemoteEnabled', true)
         ->setOption('enable_javascript', true)->stream(4 . '_' . now()->format('YmdHis') . '_factura-de-pago.pdf');
        //dd($request->resolucion);
    }

    public function pdfResMasiva( Request $request ) {

        $DB = tenant()->financieroDB();

        $ids = $request->input('resolucion', []); // Espera un array de IDs

        if (empty($ids)) {
            return response()->json(['error' => 'No se recibieron IDs de resolución'], 422);
        }

        $resolucion = FacturasMasivas::whereIn('resolucion', $ids)->orderBy('resolucion')->get();

       //$resolucion = FacturasMasivas::where('resolucion', '>', 760)->where('resolucion', '<=', 800)->get();
        $configBasica = $DB->table('configbasica')->where('estado', 'S')->first();

        $tesoParametros = $DB->table('tesoparametros')->where('estado', 'S')->first();


        //informacion del predio
        $infoPredio = [];
        for ($i=0; $i < count($resolucion); $i++) {
            $infoPredio[$i] = PredioInformacion::where('predio_id', $resolucion[$i]->predio_id)
                                        ->orderByDesc('created_at')
                                        ->first();
            $resolucion[$i]->infoPredio = $infoPredio[$i];
        }
       

        return Pdf::loadView('pdf.factura_predial_masiva_todos', [
            'resoluciones' => $resolucion->toArray(),
            'configBasica' => $configBasica,
            'infoPredio' => $infoPredio,
            'tesoParametros' => $tesoParametros
        ])->setPaper('letter', 'portrait')
         ->setOption('isPhpEnabled', true)
         ->setOption('isRemoteEnabled', true)
         ->setOption('enable_javascript', true)->stream(4 . '_' . now()->format('YmdHis') . '_factura-de-pago.pdf');
        //dd($request->resolucion);
    }
    /* public function pdfResMasiva()
{
    $DB = tenant()->financieroDB();
    $configBasica = $DB->table('configbasica')->where('estado', 'S')->first();
    $tesoParametros = $DB->table('tesoparametros')->where('estado', 'S')->first();

    // Obtener todas las resoluciones distintas
    $resolucionesDistintas = FacturasMasivas::select('resolucion')
                          ->distinct()
                          ->orderBy('resolucion')
                          ->get()
                          ->pluck('resolucion');

    return response()->stream(function() use ($resolucionesDistintas, $configBasica, $tesoParametros) {
        foreach ($resolucionesDistintas as $numeroResolucion) {
            $resoluciones = FacturasMasivas::with(['infoPredio' => function($query) {
                                $query->latest();
                            }])
                            ->where('resolucion', $numeroResolucion)
                            ->orderBy('vigencia', 'desc')
                            ->get();

            $infoPredio = $resoluciones->pluck('infoPredio')->filter()->all();

            $pdf = Pdf::loadView('pdf.factura_predial_masiva_todos', [
                'resoluciones' => $resoluciones->toArray(),
                'configBasica' => $configBasica,
                'infoPredio' => $infoPredio,
                'tesoParametros' => $tesoParametros,
                'currentResolucion' => $numeroResolucion
            ])
            ->setPaper('letter', 'portrait')
            ->setOption('isPhpEnabled', true);
            
            echo $pdf->output();
            flush();
            
            // Agregar salto de página entre resoluciones
            echo "<div style='page-break-after: always;'></div>";
            
            unset($pdf, $resoluciones, $infoPredio);
            gc_collect_cycles();
        }
    }, 200, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'inline; filename="facturas_por_resolucion_'.now()->format('YmdHis').'.pdf"'
    ]);
} */
}
