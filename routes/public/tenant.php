<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use App\Organization\Models\Tesoreria\Predio;
use App\Organization\Http\Controllers\Tesoreria\EstadoCuentaController;
use App\Organization\Http\Controllers\Tesoreria\FacturaPredialController;
use App\Organization\Http\Controllers\Tesoreria\PazYSalvoController;
use App\Organization\Http\Controllers\Tesoreria\PrescripcionController;
use App\Organization\Http\Controllers\Tesoreria\NotificacionesController;
use App\Organization\Http\Controllers\Tesoreria\WompiController;
use App\Organization\Http\Controllers\Tesoreria\WompiWebhookController;
use App\Organization\Http\Controllers\Tesoreria\EcollectController;
use App\Organization\Http\Controllers\Tesoreria\EcollectWebhookController;
use App\Organization\Http\Controllers\Tesoreria\NuveiController;
use App\Organization\Http\Controllers\Tesoreria\NuveiWebhookController;

Route::name('public.')
->middleware([
    'web',
    PreventAccessFromCentralDomains::class,
    InitializeTenancyBySubdomain::class,
])
->group(function () {
    Route::resource('estado_cuentas', EstadoCuentaController::class)->only(['store', 'show']);
    Route::resource('factura_predials', FacturaPredialController::class)->only(['store', 'show']);
    Route::resource('paz_y_salvos', PazYSalvoController::class)->only(['store', 'show']);

    Route::get('/', fn () => inertia('Public/Index'))->name('index');

    Route::get('/impuesto_predial_unificado', function (Request $request) {
        if ($request->has('search') && $request->input('search') !== null && $request->input('search') !== '') {
            $predios = Predio::search($request->input('search'));
        }

        if ($request->has('predio_id') && $request->input('predio_id') !== null && $request->input('predio_id') !== '') {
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

    //Route::get('/notificaciones', fn () => inertia('Public/NotificacionesJuridicas'))->name('notificaciones');
    Route::get('/notificaciones', [NotificacionesController::class, 'index'])->name('notificaciones');
    Route::get('/notificaciones/buscar', [NotificacionesController::class, 'buscar'])->name('notifiaciones.buscar');
    Route::get('/notificaciones/download', [NotificacionesController::class, 'pdfRes'])->name('notificaciones.download');
    Route::get('/notificaciones/downloadMasiva', [NotificacionesController::class, 'pdfResMasiva'])->name('notificaciones.downloadMasiva');

    Route::get('/prescripciones/importInfo', [PrescripcionController::class, 'importInfo'])->name('prescripciones.importInfo');

    Route::get('/wompi/review/{predialTransaction}', [WompiController::class, 'reviewPayment'])->name('wompi.review');
    Route::post('/wompi/transaction', [WompiController::class, 'createTransaction'])->name('wompi.transaction');
    Route::post('/wompi/webhook', [WompiWebhookController::class, 'handleWebhook'])->name('wompi.webhook');
    Route::post('/wompi/sandbox_webhook', [WompiWebhookController::class, 'handleSandboxWebhook'])->name('wompi.sandbox_webhook');

    Route::get('/ecollect/review/{predialTransaction}', [EcollectController::class, 'reviewPayment'])->name('ecollect.review');
    Route::post('/ecollect/transaction', [EcollectController::class, 'createTransaction'])->name('ecollect.transaction');
    Route::post('/ecollect/webhook', [EcollectWebhookController::class, 'handleWebhook'])->name('ecollect.webhook');
    //Route::post('/ecollect/session', [EcollectController::class, 'getSessionToken'])->name('ecollect.session');

    Route::get('/nuvei/review/{predialTransaction}', [NuveiController::class, 'reviewPayment'])->name('nuvei.review');
    Route::post('/nuvei/transaction', [NuveiController::class, 'createTransaction'])->name('nuvei.transaction');
    Route::post('/pago_confirmado_nuvei', [NuveiWebhookController::class, 'handleWebhook'])->name('pago_confirmado_nuvei'); // No se puede cambiar esta url, //TODO: hay que cambiar esta url
});
