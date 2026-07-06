<?php

use App\Private\Http\Controllers\Treasury;
use App\Private\Http\Controllers\Treasury\PropertyTax;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::name('treasury.')->prefix('treasury')
    ->group(function () {

        /* - Treasury - */

        Route::get('/', fn () => Inertia::render('treasury/Index'))->name('index');

        Route::resource('fiscal_units', Treasury\FiscalUnitController::class)
            ->only(['index', 'show', 'store', 'update', 'destroy']);
        Route::patch('fiscal_units/{fiscal_unit}/active_toggle', [Treasury\FiscalUnitController::class, 'activeToggle'])
            ->name('fiscal_units.active_toggle');

        Route::post('fiscal_units/{fiscal_unit}/values', [Treasury\FiscalUnitValueController::class, 'store'])
            ->name('fiscal_unit_values.store');
        Route::patch('fiscal_unit_values/{fiscal_unit_value}', [Treasury\FiscalUnitValueController::class, 'update'])
            ->name('fiscal_unit_values.update');
        Route::patch('fiscal_unit_values/{fiscal_unit_value}/active_toggle', [Treasury\FiscalUnitValueController::class, 'activeToggle'])
            ->name('fiscal_unit_values.active_toggle');
        Route::delete('fiscal_unit_values/{fiscal_unit_value}', [Treasury\FiscalUnitValueController::class, 'destroy'])
            ->name('fiscal_unit_values.destroy');

        Route::post('interest_rates/upsert', [Treasury\InterestRateController::class, 'upsert'])
            ->name('interest_rates.upsert');
        Route::resource('interest_rates', Treasury\InterestRateController::class)
            ->only(['index', 'destroy']);
        Route::patch('interest_rates/{interest_rate}/active_toggle', [Treasury\InterestRateController::class, 'activeToggle'])
            ->name('interest_rates.active_toggle');

        Route::resource('properties', Treasury\PropertyController::class)
            ->withTrashed()
            ->only(['index', 'show']);
        Route::patch('properties/{property}/trashed_toggle', [Treasury\PropertyController::class, 'trashedToggle'])
            ->withTrashed()
            ->name('properties.trashed_toggle');
        Route::patch('properties/owners/{property_owner}/main_toggle', [Treasury\PropertyController::class, 'mainOwnerToggle'])
            ->name('properties.owners.main_toggle');

        Route::resource('property_data_imports', Treasury\PropertyDataImportResultController::class)
            ->only(['index', 'create', 'store', 'show'])
            ->parameters(['property_data_imports' => 'importResult']);
        Route::get('property_data_imports/{importResult}/file', [Treasury\PropertyDataImportResultController::class, 'file'])
            ->name('property_data_imports.file');

        Route::resource('invoices', PropertyTax\InvoiceController::class)
            ->only(['index']);

        Route::resource('account_statements', PropertyTax\AccountStatementController::class)
            ->withTrashed()
            ->only(['index']);

        Route::resource('properties.account_statements', PropertyTax\AccountStatementController::class)
            ->withTrashed()
            ->only(['index', 'create', 'store', 'show']);
        Route::get('properties/{property}/account_statements/{account_statement}/download', [PropertyTax\AccountStatementController::class, 'download'])
            ->withTrashed()
            ->name('properties.account_statements.download');

        Route::resource('properties.invoices', PropertyTax\InvoiceController::class)
            ->withTrashed()
            ->only(['index', 'create', 'store', 'show', 'destroy']);
        Route::patch('properties/{property}/invoices/{invoice}/trashed_toggle', [PropertyTax\InvoiceController::class, 'trashedToggle'])
            ->withTrashed()
            ->name('properties.invoices.trashed_toggle');
        Route::get('properties/{property}/invoices/{invoice}/download', [PropertyTax\InvoiceController::class, 'download'])
            ->withTrashed()
            ->name('properties.invoices.download');

        Route::resource('persuasive_notices', PropertyTax\PersuasiveNoticeController::class)
            ->withTrashed()
            ->only(['index']);

        Route::resource('properties.persuasive_notices', PropertyTax\PersuasiveNoticeController::class)
            ->withTrashed()
            ->only(['index', 'create', 'store', 'show', 'destroy'])
            ->parameters(['persuasive_notices' => 'persuasive_notice']);
        Route::patch('properties/{property}/persuasive_notices/{persuasive_notice}/trashed_toggle', [PropertyTax\PersuasiveNoticeController::class, 'trashedToggle'])
            ->withTrashed()
            ->name('properties.persuasive_notices.trashed_toggle');
        Route::get('properties/{property}/persuasive_notices/{persuasive_notice}/download', [PropertyTax\PersuasiveNoticeController::class, 'download'])
            ->withTrashed()
            ->name('properties.persuasive_notices.download');
        Route::get('properties/{property}/persuasive_notices/{persuasive_notice}/word', [PropertyTax\PersuasiveNoticeController::class, 'word'])
            ->withTrashed()
            ->name('properties.persuasive_notices.word');

        Route::resource('mass_invoice_generations', PropertyTax\MassInvoiceGenerationController::class)
            ->only(['index', 'create', 'store', 'show']);
        Route::get('mass_invoice_generations/{mass_invoice_generation}/download', [PropertyTax\MassInvoiceGenerationController::class, 'download'])
            ->name('mass_invoice_generations.download');
        Route::post('mass_invoice_generations/{mass_invoice_generation}/bundle', [PropertyTax\MassInvoiceGenerationController::class, 'bundle'])
            ->name('mass_invoice_generations.bundle');
        Route::get('mass_invoice_generations/{mass_invoice_generation}/bundle/{type}', [PropertyTax\MassInvoiceGenerationController::class, 'downloadBundle'])
            ->whereIn('type', ['pdf', 'zip'])
            ->name('mass_invoice_generations.bundle.download');

        Route::resource('mass_account_statement_generations', PropertyTax\MassAccountStatementGenerationController::class)
            ->only(['index', 'create', 'store', 'show'])
            ->parameters(['mass_account_statement_generations' => 'generation']);
        Route::get('mass_account_statement_generations/{generation}/download', [PropertyTax\MassAccountStatementGenerationController::class, 'download'])
            ->name('mass_account_statement_generations.download');

        Route::get('notifications', [PropertyTax\NotificationController::class, 'index'])
            ->name('notifications.index');

        /* - Property Tax - */

        Route::name('property_tax.')->prefix('property_tax')->group(function () {
            Route::get('/', fn () => Inertia::render('treasury/property-tax/Index'))->name('index');
        });

        Route::name('property_tax_settings.')->prefix('property_tax/settings')->group(function () {
            Route::resource('property_types', Treasury\PropertyTypeController::class)
                ->except(['show']);
            Route::patch('property_types/{property_type}/active_toggle', [Treasury\PropertyTypeController::class, 'activeToggle'])
                ->name('property_types.active_toggle');

            Route::resource('interest_discounts', PropertyTax\InterestDiscountController::class)
                ->except(['show']);
            Route::patch('interest_discounts/{interest_discount}/active_toggle', [PropertyTax\InterestDiscountController::class, 'activeToggle'])
                ->name('interest_discounts.active_toggle');

            Route::resource('statutes', PropertyTax\StatuteController::class)
                ->except([]);
            Route::patch('statutes/{statute}/active_toggle', [PropertyTax\StatuteController::class, 'activeToggle'])
                ->name('statutes.active_toggle');

            Route::resource('rate_settings', PropertyTax\RateSettingController::class)
                ->except(['show']);

            Route::resource('rate_filters', PropertyTax\RateFilterController::class)
                ->except(['show']);

            Route::resource('rate_caps', PropertyTax\RateCapController::class)
                ->except(['show']);
            Route::patch('rate_settings/{rate_setting}/active_toggle', [PropertyTax\RateSettingController::class, 'activeToggle'])
                ->name('rate_settings.active_toggle');

            Route::resource('incentive_discounts', PropertyTax\IncentiveDiscountController::class)
                ->except(['show']);
            Route::patch('incentive_discounts/{incentive_discount}/active_toggle', [PropertyTax\IncentiveDiscountController::class, 'activeToggle'])
                ->name('incentive_discounts.active_toggle');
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
