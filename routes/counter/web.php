<?php

use App\Counter\Http\Controllers\Page\ElectronicPaymentController;
use App\Counter\Http\Controllers\Page\HelpController;
use App\Counter\Http\Controllers\Page\HomeController;
use App\Counter\Http\Controllers\Page\LegalNotificationController;
use App\Counter\Http\Controllers\Page\PropertyTaxController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

require __DIR__.'/auth.php';

Route::get('/predial', [PropertyTaxController::class, 'index'])->name('property-tax.index');
Route::get('/predial/buscar', [PropertyTaxController::class, 'search'])->name('property-tax.search');
Route::get('/predial/{property}', [PropertyTaxController::class, 'show'])->name('property-tax.show');
Route::post('/predial/{property}/pagar', [ElectronicPaymentController::class, 'initiate'])->name('property-tax.payment.initiate');
Route::get('/predial/pago/{electronicPayment}', [ElectronicPaymentController::class, 'result'])->name('property-tax.payment.result');
// Where the gateways return the payments started before the address above.
Route::get('/predial/{property}/pago/{electronicPayment}', fn (string $property, string $electronicPayment) => to_route('counter.property-tax.payment.result', $electronicPayment));
Route::get('/predial/{property}/facturas/{invoice}/descargar', [PropertyTaxController::class, 'downloadInvoice'])->name('property-tax.invoice.download');
Route::get('/predial/{property}/facturas-autorizadas/{authorized_invoice}/descargar', [PropertyTaxController::class, 'downloadAuthorizedInvoice'])->name('property-tax.authorized-invoice.download');
Route::get('/predial/{property}/estados/{account_statement}/descargar', [PropertyTaxController::class, 'downloadAccountStatement'])->name('property-tax.account-statement.download');
Route::get('/predial/{property}/paz-y-salvo/{clearance_certificate}/descargar', [PropertyTaxController::class, 'downloadClearanceCertificate'])->name('property-tax.clearance-certificate.download');

Route::get('/notificaciones', [LegalNotificationController::class, 'index'])->name('legal-notifications.index');
Route::get('/notificaciones/lote/descargar', [LegalNotificationController::class, 'downloadBatch'])->name('legal-notifications.batch.download');
Route::get('/notificaciones/{invoice}/descargar', [LegalNotificationController::class, 'download'])->name('legal-notifications.download');

Route::get('/ayuda', [HelpController::class, 'index'])->name('help.index');

// Route::get('/industria-comercio', [PageController::class, 'industryTax'])->name('industry-tax');
// Route::get('/servicios-publicos', [PageController::class, 'publicUtilities'])->name('utilities');

/*
    Route::resource('estado_cuentas', EstadoCuentaController::class)->only(['store', 'show']);
    Route::resource('factura_predials', FacturaPredialController::class)->only(['store', 'show']);

    Route::get('/', fn () => inertia('Index'))->name('index');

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

*/
