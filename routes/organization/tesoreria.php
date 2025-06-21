<?php

use Illuminate\Support\Facades\Route;
use App\Organization\Jobs\Tesoreria\Tasificar;
use App\Organization\Models\Tesoreria\PredioAvaluo;
use App\Organization\Http\Controllers\Tesoreria\DescuentoController;
use App\Organization\Http\Controllers\Tesoreria\DestinoEconomicoController;
use App\Organization\Http\Controllers\Tesoreria\EstadoCuentaController;
use App\Organization\Http\Controllers\Tesoreria\EstatutoController;
use App\Organization\Http\Controllers\Tesoreria\EstratificacionController;
use App\Organization\Http\Controllers\Tesoreria\FacturaMasivaController;
use App\Organization\Http\Controllers\Tesoreria\InteresController;
use App\Organization\Http\Controllers\Tesoreria\FacturaPredialController;
use App\Organization\Http\Controllers\Tesoreria\PazYSalvoController;
use App\Organization\Http\Controllers\Tesoreria\PredioEstratoController;
use App\Organization\Http\Controllers\Tesoreria\UpdateIgacController;
use App\Organization\Http\Controllers\Tesoreria\RangoAvaluoController;
use App\Organization\Http\Controllers\Tesoreria\UnidadMonetariaController;
use App\Organization\Http\Controllers\Tesoreria\VigenciaUnidadMonetariaController;
use App\Organization\Http\Controllers\Tesoreria\PredioTipoController;
use App\Organization\Http\Controllers\Tesoreria\PrescripcionController;
use App\Organization\Http\Controllers\Tesoreria\PredialIgacUpdateController;
use App\Organization\Http\Controllers\Tesoreria\CarteraPredialController;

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

    Route::get('/process', fn () => inertia('Tasificar/Process'))->name('tasificar.process');

    Route::resource('rango_avaluos', RangoAvaluoController::class)->withTrashed();
    Route::resource('estratificacions', EstratificacionController::class)->withTrashed();
});

Route::resource('estatutos', EstatutoController::class)->withTrashed();

Route::resource('update_igac', UpdateIgacController::class);

Route::get('/factura_predials/search', [FacturaPredialController::class, 'search'])->name('factura_predials.search');
Route::resource('factura_predials', FacturaPredialController::class)->withTrashed()->except(['edit', 'update']);

Route::get('/estado_cuentas/search', [EstadoCuentaController::class, 'search'])->name('estado_cuentas.search');
Route::get('/estado_cuentas/export', [EstadoCuentaController::class, 'export'])->name('estado_cuentas.export');
Route::resource('estado_cuentas', EstadoCuentaController::class)->except(['edit', 'update', 'destroy']);

Route::get('/paz_y_salvos/search', [PazYSalvoController::class, 'search'])->name('paz_y_salvos.search');
Route::resource('paz_y_salvos', PazYSalvoController::class)->withTrashed()->except(['edit', 'update']);

Route::get('/prescripcions/search', [PrescripcionController::class, 'search'])->name('prescripcions.search');
Route::resource('prescripcions', PrescripcionController::class)->withTrashed();

Route::prefix('tesoreria')->name('tesoreria.')->group(function () {
    Route::get('/predial_igac_updates/{predial_igac_update}/file', [PredialIgacUpdateController::class, 'file'])->name('predial_igac_updates.file');
    Route::resource('predial_igac_updates', PredialIgacUpdateController::class)->except(['edit', 'update', 'destroy']);

    Route::get('/cartera_predials/{cartera_predial}/csv', [CarteraPredialController::class, 'csv'])->name('cartera_predials.csv');
    Route::resource('cartera_predials', CarteraPredialController::class)->except('edit', 'update', 'destroy');

    Route::get('/factura_masivas/{factura_masiva}/pdf', [FacturaMasivaController::class, 'show_pdf'])->name('factura_masivas.pdf');
    Route::get('/factura_masivas/{factura_masiva}/{resolucion}/pdf', [FacturaMasivaController::class, 'show_one_pdf'])->name('factura_masivas.resolucion.pdf');
    Route::get('/factura_masivas/{factura_masiva}/csv', [FacturaMasivaController::class, 'download_csv'])->name('factura_masivas.download_csv');
    Route::resource('factura_masivas', FacturaMasivaController::class)->except('edit', 'update', 'destroy');
});
