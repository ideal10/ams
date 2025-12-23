<?php

use Illuminate\Support\Facades\Route;
use App\Organization\Http\Controllers\Treasury;

Route::name('treasury.')
->prefix('treasury')
->group(function () {
    // Settings
    Route::name('settings.')
    ->prefix('settings')
    ->group(function () {
        Route::resource('property_types', Treasury\Settings\PropertyTypeController::class)
            ->withTrashed();

        Route::trashedToggle('interest_discounts', Treasury\Settings\PropertyTaxInterestDiscountController::class);
        Route::resource('interest_discounts', Treasury\Settings\PropertyTaxInterestDiscountController::class)
            ->withTrashed();

        Route::trashedToggle('interest_rates', Treasury\Settings\InterestRateController::class);
        Route::resource('interest_rates', Treasury\Settings\InterestRateController::class)
            ->withTrashed();

        Route::trashedToggle('currency_units', Treasury\Settings\CurrencyUnitController::class);
        Route::resource('currency_units', Treasury\Settings\CurrencyUnitController::class)
            ->withTrashed();

        Route::trashedToggle('currency_unit_values', Treasury\Settings\CurrencyUnit\CurrencyUnitValueController::class);
        Route::resource('currency_units.currency_unit_values', Treasury\Settings\CurrencyUnit\CurrencyUnitValueController::class)
            ->withTrashed()
            ->shallow();
    });

    Route::trashedToggle('properties', Treasury\PropertyController::class);
    Route::resource('properties', Treasury\PropertyController::class)
        ->withTrashed();

    Route::trashedToggle('assessments', Treasury\Property\PropertyTaxAssessmentController::class);
    Route::resource('properties.assessments', Treasury\Property\PropertyTaxAssessmentController::class)
        ->withTrashed()
        ->shallow();

    Route::resource('account_statements', Treasury\PropertyTaxAccountStatementController::class)
        ->only('index');
    Route::resource('properties.account_statements', Treasury\Property\PropertyTaxAccountStatementController::class)
        ->withTrashed()
        ->shallow();

    Route::resource('properties.invoices', Treasury\Property\PropertyTaxInvoiceController::class)
        ->withTrashed()
        ->shallow();

    // Other routes can be added here as needed
});

/*
use App\Organization\Jobs\Treasury\Tasificar;
use App\Organization\Models\Treasury\PredioAvaluo;
use App\Organization\Http\Controllers\Treasury\DescuentoController;
use App\Organization\Http\Controllers\Treasury\DestinoEconomicoController;
use App\Organization\Http\Controllers\Treasury\EstadoCuentaController;
use App\Organization\Http\Controllers\Treasury\EstatutoController;
use App\Organization\Http\Controllers\Treasury\EstratificacionController;
use App\Organization\Http\Controllers\Treasury\FacturaMasivaController;
use App\Organization\Http\Controllers\Treasury\InteresController;
use App\Organization\Http\Controllers\Treasury\FacturaPredialController;
use App\Organization\Http\Controllers\Treasury\PazYSalvoController;
use App\Organization\Http\Controllers\Treasury\PredioEstratoController;
use App\Organization\Http\Controllers\Treasury\UpdateIgacController;
use App\Organization\Http\Controllers\Treasury\RangoAvaluoController;
use App\Organization\Http\Controllers\Treasury\UnidadMonetariaController;
use App\Organization\Http\Controllers\Treasury\VigenciaUnidadMonetariaController;
use App\Organization\Http\Controllers\Treasury\PredioTipoController;
use App\Organization\Http\Controllers\Treasury\PrescripcionController;
use App\Organization\Http\Controllers\Treasury\PredialIgacUpdateController;
use App\Organization\Http\Controllers\Treasury\CarteraPredialController;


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
*/
