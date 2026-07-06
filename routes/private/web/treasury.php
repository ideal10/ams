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

