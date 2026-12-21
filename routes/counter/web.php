<?php

use App\Counter\Http\Controllers\Page\ElectronicPaymentController;
use App\Counter\Http\Controllers\Page\HelpController;
use App\Counter\Http\Controllers\Page\HomeController;
use App\Counter\Http\Controllers\Page\IcaTax\IcaTaxPortalController;
use App\Counter\Http\Controllers\Page\IcaTax\IcaTaxPortalDeclarationController;
use App\Counter\Http\Controllers\Page\IcaTax\IcaTaxPortalDocumentController;
use App\Counter\Http\Controllers\Page\IcaTax\IcaTaxVerificationController;
use App\Counter\Http\Controllers\Page\LegalNotificationController;
use App\Counter\Http\Controllers\Page\PropertyTaxController;
use App\Enums\TenantFeature;
use App\Office\Http\Middleware\EnsureTenantFeature;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

require __DIR__.'/auth.php';

Route::get('/predial', [PropertyTaxController::class, 'index'])->name('property-tax.index');
Route::get('/predial/buscar', [PropertyTaxController::class, 'search'])->name('property-tax.search');
Route::get('/predial/{property}', [PropertyTaxController::class, 'show'])->name('property-tax.show');
Route::post('/predial/{property}/pagar', [ElectronicPaymentController::class, 'initiate'])->name('property-tax.payment.initiate');
Route::get('/pago/{electronicPayment}', [ElectronicPaymentController::class, 'result'])->name('payment.result');
// Where the gateways return the payments started before the address above.
Route::get('/predial/{property}/pago/{electronicPayment}', fn (string $property, string $electronicPayment) => to_route('counter.payment.result', $electronicPayment));
Route::get('/predial/{property}/facturas/{invoice}/descargar', [PropertyTaxController::class, 'downloadInvoice'])->name('property-tax.invoice.download');
Route::get('/predial/{property}/facturas-autorizadas/{authorized_invoice}/descargar', [PropertyTaxController::class, 'downloadAuthorizedInvoice'])->name('property-tax.authorized-invoice.download');
Route::get('/predial/{property}/estados/{account_statement}/descargar', [PropertyTaxController::class, 'downloadAccountStatement'])->name('property-tax.account-statement.download');
Route::get('/predial/{property}/paz-y-salvo/{clearance_certificate}/descargar', [PropertyTaxController::class, 'downloadClearanceCertificate'])->name('property-tax.clearance-certificate.download');

Route::get('/notificaciones', [LegalNotificationController::class, 'index'])->name('legal-notifications.index');
Route::get('/notificaciones/lote/descargar', [LegalNotificationController::class, 'downloadBatch'])->name('legal-notifications.batch.download');
Route::get('/notificaciones/{invoice}/descargar', [LegalNotificationController::class, 'download'])->name('legal-notifications.download');

Route::get('/ayuda', [HelpController::class, 'index'])->name('help.index');

// Industria y comercio (ICA): filed and paid in AMS only with `ica-tax` on (404 otherwise).
Route::middleware(EnsureTenantFeature::class.':'.TenantFeature::IcaTax->value)->prefix('industria-comercio')->name('ica.')->group(function () {
    Route::get('/verificar/{code}', [IcaTaxVerificationController::class, 'show'])->middleware('throttle:30,1')->name('verify');

    Route::middleware('auth:counter')->group(function () {
        Route::get('/', [IcaTaxPortalController::class, 'index'])->name('index');
        Route::post('/vincular', [IcaTaxPortalController::class, 'link'])->middleware('throttle:5,1')->name('link');
        Route::get('/inscripcion', [IcaTaxPortalController::class, 'createRegistration'])->name('registration.create');
        Route::post('/inscripcion', [IcaTaxPortalController::class, 'storeRegistration'])->middleware('throttle:5,1')->name('registration.store');
        Route::get('/contribuyentes/{taxpayer}', [IcaTaxPortalController::class, 'show'])->name('taxpayers.show');

        Route::get('/contribuyentes/{taxpayer}/declaraciones/nueva', [IcaTaxPortalDeclarationController::class, 'create'])->name('declarations.create');
        Route::post('/contribuyentes/{taxpayer}/declaraciones', [IcaTaxPortalDeclarationController::class, 'store'])->middleware('throttle:20,1')->name('declarations.store');
        Route::post('/contribuyentes/{taxpayer}/declaraciones/calcular', [IcaTaxPortalDeclarationController::class, 'preview'])->middleware('throttle:60,1')->name('declarations.preview');
        Route::get('/declaraciones/{declaration}', [IcaTaxPortalDeclarationController::class, 'show'])->name('declarations.show');
        Route::get('/declaraciones/{declaration}/editar', [IcaTaxPortalDeclarationController::class, 'edit'])->name('declarations.edit');
        Route::put('/declaraciones/{declaration}', [IcaTaxPortalDeclarationController::class, 'update'])->middleware('throttle:20,1')->name('declarations.update');
        Route::post('/declaraciones/{declaration}/firmar', [IcaTaxPortalDeclarationController::class, 'sign'])->middleware('throttle:5,1')->name('declarations.sign');
        Route::post('/declaraciones/{declaration}/recibos', [IcaTaxPortalDeclarationController::class, 'issueSlip'])->middleware('throttle:10,1')->name('declarations.slips.store');
        Route::get('/declaraciones/{declaration}/pdf', [IcaTaxPortalDocumentController::class, 'declaration'])->middleware('throttle:30,1')->name('declarations.pdf');
        Route::get('/recibos/{slip}/pdf', [IcaTaxPortalDocumentController::class, 'slip'])->middleware('throttle:30,1')->name('slips.pdf');
    });
});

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
