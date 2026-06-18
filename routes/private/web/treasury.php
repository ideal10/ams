<?php

use App\Private\Http\Controllers\Treasury;
use App\Private\Http\Controllers\Treasury\PropertyTax;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::name('treasury.')->prefix('treasury')
    ->group(function () {

        /* - Treasury - */

        Route::get('/', fn () => Inertia::render('treasury/Index'))->name('index');

        Route::resource('currency_units', Treasury\CurrencyUnitController::class)
            ->withTrashed()
            ->only(['index', 'show', 'store', 'update', 'destroy']);
        Route::patch('currency_units/{currency_unit}/trashed_toggle', [Treasury\CurrencyUnitController::class, 'trashedToggle'])
            ->withTrashed()
            ->name('currency_units.trashed_toggle');

        Route::post('currency_units/{currency_unit}/values', [Treasury\CurrencyUnitValueController::class, 'store'])
            ->name('currency_unit_values.store');
        Route::patch('currency_unit_values/{currency_unit_value}', [Treasury\CurrencyUnitValueController::class, 'update'])
            ->withTrashed()
            ->name('currency_unit_values.update');
        Route::patch('currency_unit_values/{currency_unit_value}/trashed_toggle', [Treasury\CurrencyUnitValueController::class, 'trashedToggle'])
            ->withTrashed()
            ->name('currency_unit_values.trashed_toggle');
        Route::delete('currency_unit_values/{currency_unit_value}', [Treasury\CurrencyUnitValueController::class, 'destroy'])
            ->withTrashed()
            ->name('currency_unit_values.destroy');

        Route::resource('interest_rates', Treasury\InterestRateController::class)
            ->withTrashed()
            ->except(['show']);
        Route::patch('interest_rates/{interest_rate}/trashed_toggle', [Treasury\InterestRateController::class, 'trashedToggle'])
            ->withTrashed()
            ->name('interest_rates.trashed_toggle');

        Route::resource('properties', Treasury\PropertyController::class)
            ->withTrashed()
            ->only(['index', 'show']);
        Route::patch('properties/{property}/trashed_toggle', [Treasury\PropertyController::class, 'trashedToggle'])
            ->withTrashed()
            ->name('properties.trashed_toggle');
        Route::patch('properties/owners/{property_owner}/main_toggle', [Treasury\PropertyController::class, 'mainOwnerToggle'])
            ->name('properties.owners.main_toggle');

        Route::get('assessments/{assessment}', [PropertyTax\AssessmentController::class, 'show'])
            ->withTrashed()
            ->name('assessments.show');

        Route::resource('account_statements', PropertyTax\AccountStatementController::class)
            ->withTrashed()
            ->only(['index']);

        Route::resource('properties.assessments', PropertyTax\AssessmentController::class)
            ->withTrashed()
            ->only(['index', 'create']);

        Route::resource('properties.account_statements', PropertyTax\AccountStatementController::class)
            ->withTrashed()
            ->only(['index', 'create', 'store']);

        /* - Property Tax - */

        Route::name('property_tax.')->prefix('property_tax')->group(function () {
            Route::get('/', fn () => Inertia::render('treasury/property-tax/Index'))->name('index');
        });

        Route::name('property_tax_settings.')->prefix('property_tax/settings')->group(function () {
            Route::resource('property_types', Treasury\PropertyTypeController::class)
                ->withTrashed()
                ->except(['show']);
            Route::patch('property_types/{property_type}/trashed_toggle', [Treasury\PropertyTypeController::class, 'trashedToggle'])
                ->withTrashed()
                ->name('property_types.trashed_toggle');

            Route::resource('interest_discounts', PropertyTax\InterestDiscountController::class)
                ->withTrashed()
                ->except(['show']);
            Route::patch('interest_discounts/{interest_discount}/trashed_toggle', [PropertyTax\InterestDiscountController::class, 'trashedToggle'])
                ->withTrashed()
                ->name('interest_discounts.trashed_toggle');

            Route::resource('statutes', PropertyTax\StatuteController::class)
                ->withTrashed()
                ->except(['show']);
            Route::patch('statutes/{statute}/trashed_toggle', [PropertyTax\StatuteController::class, 'trashedToggle'])
                ->withTrashed()
                ->name('statutes.trashed_toggle');

            Route::resource('rate_settings', PropertyTax\RateSettingController::class)
                ->withTrashed()
                ->except(['show']);
            Route::patch('rate_settings/{rate_setting}/trashed_toggle', [PropertyTax\RateSettingController::class, 'trashedToggle'])
                ->withTrashed()
                ->name('rate_settings.trashed_toggle');

            Route::resource('incentive_discounts', PropertyTax\IncentiveDiscountController::class)
                ->withTrashed()
                ->except(['show']);
            Route::patch('incentive_discounts/{incentive_discount}/trashed_toggle', [PropertyTax\IncentiveDiscountController::class, 'trashedToggle'])
                ->withTrashed()
                ->name('incentive_discounts.trashed_toggle');
        });
    });

/*
use App\Private\Jobs\Treasury\Tasificar;
use App\Private\Models\Treasury\PredioAvaluo;
use App\Private\Http\Controllers\Treasury\DescuentoController;
use App\Private\Http\Controllers\Treasury\DestinoEconomicoController;
use App\Private\Http\Controllers\Treasury\EstadoCuentaController;
use App\Private\Http\Controllers\Treasury\EstatutoController;
use App\Private\Http\Controllers\Treasury\EstratificacionController;
use App\Private\Http\Controllers\Treasury\FacturaMasivaController;
use App\Private\Http\Controllers\Treasury\InteresController;
use App\Private\Http\Controllers\Treasury\FacturaPredialController;
use App\Private\Http\Controllers\Treasury\PazYSalvoController;
use App\Private\Http\Controllers\Treasury\PredioEstratoController;
use App\Private\Http\Controllers\Treasury\UpdateIgacController;
use App\Private\Http\Controllers\Treasury\UnidadMonetariaController;
use App\Private\Http\Controllers\Treasury\VigenciaUnidadMonetariaController;
use App\Private\Http\Controllers\Treasury\PredioTipoController;
use App\Private\Http\Controllers\Treasury\PrescripcionController;
use App\Private\Http\Controllers\Treasury\PredialIgacUpdateController;
use App\Private\Http\Controllers\Treasury\CarteraPredialController;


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
