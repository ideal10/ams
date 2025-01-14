<?php

use App\Jobs\Tesoreria\Tasificar;
use App\Models\Tesoreria\Predio;
use App\Models\Tesoreria\PredioAvaluo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByPath;
use App\Http\Middleware\FinancieroAuth;
use App\Http\Middleware\SetTenantDefaultParameter;
use App\Http\Controllers\UserController;
use App\Http\Controllers\Tesoreria\DescuentoController;
use App\Http\Controllers\Tesoreria\DestinoEconomicoController;
use App\Http\Controllers\Tesoreria\EstadoCuentaController;
use App\Http\Controllers\Tesoreria\EstatutoController;
use App\Http\Controllers\Tesoreria\EstratificacionController;
use App\Http\Controllers\Tesoreria\FacturaMasivaController;
use App\Http\Controllers\Tesoreria\InteresController;
use App\Http\Controllers\Tesoreria\FacturaPredialController;
use App\Http\Controllers\Tesoreria\PazYSalvoController;
use App\Http\Controllers\Tesoreria\PredioEstratoController;
use App\Http\Controllers\Tesoreria\UploadIgacController;
use App\Http\Controllers\Tesoreria\UpdateIgacController;
use App\Http\Controllers\Tesoreria\RangoAvaluoController;
use App\Http\Controllers\Tesoreria\UnidadMonetariaController;
use App\Http\Controllers\Tesoreria\VigenciaUnidadMonetariaController;
use App\Http\Controllers\Tesoreria\PredioTipoController;
use App\Http\Controllers\Tesoreria\PrescripcionController;
use App\Http\Controllers\Tesoreria\NotificacionesController;
use App\Http\Controllers\Tesoreria\WompiController;
use App\Http\Controllers\Tesoreria\WompiWebhookController;
use App\Http\Controllers\Tesoreria\EcollectController;
use App\Http\Controllers\Tesoreria\EcollectWebhookController;
use App\Http\Controllers\Tesoreria\NuveiController;
use App\Http\Controllers\Tesoreria\NuveiWebhookController;
use App\Http\Controllers\GestionHumana\OperadorController;
use App\Http\Controllers\GestionHumana\RawPlanillaController;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| Here you can register the tenant routes for your application.
| These routes are loaded by the TenantRouteServiceProvider.
|
| Feel free to customize them however you want. Good luck!
|
*/

Route::group([
    'prefix' => '/{tenant}',
    'middleware' => [
        'web',
        InitializeTenancyByPath::class,
        SetTenantDefaultParameter::class
    ]
], function () {
    Route::group([
        'prefix' => '/financiero',
        'middleware' => FinancieroAuth::class
    ], function () {
        Route::get('/login', fn () => inertia('Login'))->withoutMiddleware(FinancieroAuth::class)->name('login');

        Route::get('/', fn () => inertia('Index'))->name('index');

        Route::resource('users', UserController::class, ['only' => ['update']]);

        Route::prefix('parametros')->group(function () {
            Route::get('/', fn () => inertia('Parametros/Index'))->name('parametros.index');

            Route::resource('destino_economicos', DestinoEconomicoController::class)->withTrashed();
            Route::resource('unidad_monetarias', UnidadMonetariaController::class)->withTrashed();
            Route::resource('vigencia_unidad_monetarias', VigenciaUnidadMonetariaController::class)->withTrashed();
            Route::resource('predio_tipos', PredioTipoController::class)->withTrashed();
            Route::resource('predio_estratos', PredioEstratoController::class)->withTrashed();
            Route::resource('interes', InteresController::class)->withTrashed();
            Route::resource('descuentos', DescuentoController::class)->withTrashed();
        });

        Route::prefix('tasificar')->group(function () {
            Route::get('/', fn () => inertia('Tasificar/Index'))->name('tasificar.index');

            Route::get('/dispatch', function () {
                Tasificar::dispatch();

                return to_route('tasificar.process');
            })->name('tasificar.dispatch');

            Route::get('/process', fn () => inertia('Tasificar/Process', [
                'predios' => PredioAvaluo::where('tasa_por_mil', -1)->get(),
                'prediosTasa' => PredioAvaluo::whereNot('tasa_por_mil', -1)->get()
            ]))->name('tasificar.process');

            Route::resource('rango_avaluos', RangoAvaluoController::class)->withTrashed();
            Route::resource('estratificacions', EstratificacionController::class)->withTrashed();
        });

        Route::resource('estatutos', EstatutoController::class)->withTrashed();

        Route::resource('upload_igac', UploadIgacController::class);
        Route::resource('update_igac', UpdateIgacController::class);

        Route::get('/factura_predials/search', [FacturaPredialController::class, 'search'])->name('factura_predials.search');
        Route::resource('factura_predials', FacturaPredialController::class)->withTrashed()->except(['edit', 'update']);

        Route::get('/estado_cuentas/search', [EstadoCuentaController::class, 'search'])->name('estado_cuentas.search');
        Route::get('/estado_cuentas/export', [EstadoCuentaController::class, 'export'])->name('estado_cuentas.export');
        Route::resource('estado_cuentas', EstadoCuentaController::class)->except(['edit', 'update', 'destroy']);

        Route::get('/paz_y_salvos/search', [PazYSalvoController::class, 'search'])->name('paz_y_salvos.search');
        Route::resource('paz_y_salvos', PazYSalvoController::class)->withTrashed()->except(['edit', 'update']);

        Route::get('/factura_masivas/{factura_masiva}/pdf', [FacturaMasivaController::class, 'show_pdf'])->name('factura_masivas.show_pdf');
        Route::get('/factura_masivas/{factura_masiva}/pdf/{resolucion}', [FacturaMasivaController::class, 'show_one_pdf'])->name('factura_masivas.show_one_pdf');
        Route::get('/factura_masivas/{factura_masiva}/csv', [FacturaMasivaController::class, 'download_csv'])->name('factura_masivas.download_csv');
        Route::resource('factura_masivas', FacturaMasivaController::class)->withTrashed();

        Route::get('/prescripcions/search', [PrescripcionController::class, 'search'])->name('prescripcions.search');
        Route::resource('prescripcions', PrescripcionController::class)->withTrashed();

        Route::prefix('gestion_humana')->group(function () {
            Route::resource('raw_planillas', RawPlanillaController::class)->except(['show', 'edit', 'update']);
        });
    });

    Route::name('public.')->group(function () {
        Route::resource('estado_cuentas', EstadoCuentaController::class)->only(['store', 'show']);
        Route::resource('factura_predials', FacturaPredialController::class)->only(['store', 'show']);
        Route::resource('paz_y_salvos', PazYSalvoController::class)->only(['store', 'show']);

        Route::get('/', fn () => inertia('Public/Index'))->name('index');

        Route::get('/impuesto_predial_unificado', function (Request $request) {
            if ($request->has('search') && $request->query('search') !== null && $request->query('search') !== '') {
                $predios = Predio::search($request->query('search'));
            }

            if ($request->has('predio_id') && $request->query('predio_id') !== null && $request->query('predio_id') !== '') {
                $predio = Predio::find($request->input('predio_id'));
                $predio_show = Predio::show($predio);

                if (count($predio_show['liquidacion']['vigencias']) <= 0) {
                    $propietarios = $predio->propietarios()
                        ->select(['orden', 'documento', 'nombre_propietario'])
                        ->distinct()
                        ->whereNot('orden', $predio_show['orden'])
                        ->orderByDesc('created_at')
                        ->get()->map(function ($propietario) use ($predio) {
                            $propietario->id = $predio->propietarios()
                                ->select('id')
                                ->where([
                                    ['orden', '=', $propietario->orden],
                                    ['documento', '=', $propietario->documento],
                                    ['nombre_propietario', '=', $propietario->nombre_propietario]
                                ])
                                ->first()->id;

                            return [
                                'id' => $propietario->id,
                                'orden' => $propietario->orden,
                                'documento' => $propietario->documento,
                                'nombre_propietario' => $propietario->nombre_propietario
                            ];
                        });
                }
            }

            return inertia('Public/ImpuestoPredialUnificado', [
                'predios' => $predios ?? [],
                'predio' => $predio_show ?? [],
                'propietarios' => $propietarios ?? [],
            ]);
        })->name('impuesto_predial_unificado');

        Route::get('/impuesto_industria_comercio', fn () => inertia('Public/ImpuestoIndustriaComercio'))->name('impuesto_industria_comercio');
        Route::get('/servicios_publicos', fn () => inertia('Public/ServiciosPublicos'))->name('servicios_publicos');
        Route::get('/inscripcion', fn () => inertia('Public/Inscripcion'))->name('inscripcion');
        Route::get('/normatividad', fn () => inertia('Public/Normatividad'))->name('normatividad');
        Route::get('/presentacion', fn () => inertia('Public/PresentacionElectronica'))->name('presentacion');
        Route::get('/contacto', fn () => inertia('Public/Contacto'))->name('contacto');
        Route::get('/preguntas', fn () => inertia('Public/PreguntasFrecuentes'))->name('preguntas');
        Route::get('/manuales', fn () => inertia('Public/ManualSistema'))->name('manuales');

        Route::get('/notificaciones', fn () => inertia('Public/NotificacionesJuridicas'))->name('notificaciones');
        Route::get('/notificaciones/buscar', [NotificacionesController::class, 'buscar'])->name('notifiaciones.buscar');
        Route::get('/notificaciones/download', [NotificacionesController::class, 'pdfRes'])->name('notificaciones.download');

        Route::get('/prescripciones/importInfo', [PrescripcionController::class, 'importInfo'])->name('prescripciones.importInfo');

        Route::get('/wompi/review/{predial_transaction}', [WompiController::class, 'reviewPayment'])->name('wompi.review');
        Route::post('/wompi/transaction', [WompiController::class, 'createTransaction'])->name('wompi.transaction');
        Route::get('/wompi/webhook', [WompiWebhookController::class, 'handleWebhook'])->name('wompi.webhook');

        Route::get('/ecollect/review/{predial_transaction}', [EcollectWebhookController::class, 'handleWebhook'])->name('ecollect.review');
        Route::post('/ecollect/session', [EcollectController::class, 'getSessionToken'])->name('ecollect.session');
        Route::post('/ecollect/transaction', [EcollectController::class, 'createTransaction'])->name('ecollect.transaction');

        Route::get('/nuvei/review/{predial_transaction}', [NuveiController::class, 'reviewPayment'])->name('nuvei.review');
        Route::post('/nuvei/transaction', [NuveiController::class, 'createTransaction'])->name('nuvei.transaction');
        Route::post('/pago_confirmado_nuvei', [NuveiWebhookController::class, 'handleWebhook'])->name('pago_confirmado_nuvei'); // No se puede cambiar esta url
    });
});
