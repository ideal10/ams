<?php

use App\Enums\TenantFeature;
use App\Office\Http\Controllers\ModuleIndexController;
use App\Office\Http\Controllers\Treasury;
use App\Office\Http\Controllers\Treasury\PropertyTax;
use App\Office\Http\Middleware\EnsurePersuasiveInvoiceGenerationMode;
use App\Office\Http\Middleware\EnsureTenantFeature;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::name('treasury.')->prefix('treasury')
    ->group(function () {

        /* - Treasury - */

        Route::get('/', ModuleIndexController::class)->name('index');

        // Financiero's "Importar Información IGAC" and "Actualizar Resol. IGAC" menu entries embed this path.
        Route::get('predial_igac_updates', fn () => to_route('office.treasury.property_data_imports.index'))
            ->name('predial_igac_updates.index');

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

        // Registered before the resource so its `{property}` segment does not swallow `search`.
        Route::get('properties/search', [Treasury\PropertyController::class, 'search'])
            ->name('properties.search');
        Route::resource('properties', Treasury\PropertyController::class)
            ->withTrashed()
            ->only(['index', 'show']);
        Route::patch('properties/{property}/trashed_toggle', [Treasury\PropertyController::class, 'trashedToggle'])
            ->withTrashed()
            ->name('properties.trashed_toggle');
        Route::get('properties/{property}/download', [Treasury\PropertyController::class, 'download'])
            ->withTrashed()
            ->name('properties.download');
        Route::patch('properties/owners/{property_owner}/main_toggle', [Treasury\PropertyController::class, 'mainOwnerToggle'])
            ->name('properties.owners.main_toggle');

        // Financiero's "Actualización IGAC" menu embeds this URL.
        Route::get('update_igac', fn () => to_route('office.treasury.property_mutations.index'))
            ->name('update_igac.index');
        Route::get('property_mutations/lookup', [Treasury\PropertyMutationController::class, 'lookup'])
            ->name('property_mutations.lookup');
        Route::resource('property_mutations', Treasury\PropertyMutationController::class)
            ->parameters(['property_mutations' => 'mutation']);
        Route::post('property_mutations/{mutation}/validate', [Treasury\PropertyMutationController::class, 'validateDraft'])
            ->name('property_mutations.validate');
        Route::post('property_mutations/{mutation}/apply', [Treasury\PropertyMutationController::class, 'apply'])
            ->name('property_mutations.apply');
        Route::patch('property_mutations/{mutation}/annul', [Treasury\PropertyMutationController::class, 'annul'])
            ->name('property_mutations.annul');
        Route::get('property_mutations/{mutation}/document', [Treasury\PropertyMutationController::class, 'downloadDocument'])
            ->name('property_mutations.document.download');

        Route::resource('property_data_imports', Treasury\PropertyDataImportResultController::class)
            ->only(['index', 'create', 'store', 'show'])
            ->parameters(['property_data_imports' => 'importResult']);
        Route::get('property_data_imports/{importResult}/file', [Treasury\PropertyDataImportResultController::class, 'file'])
            ->name('property_data_imports.file');

        Route::resource('invoices', PropertyTax\InvoiceController::class)
            ->only(['index']);

        Route::get('clearance_certificates', [PropertyTax\ClearanceCertificateController::class, 'index'])
            ->name('clearance_certificates.index');

        Route::resource('account_statements', PropertyTax\AccountStatementController::class)
            ->withTrashed()
            ->only(['index']);

        Route::get('agreements/export', [PropertyTax\AgreementController::class, 'export'])
            ->name('agreements.export');
        Route::resource('agreements', PropertyTax\AgreementController::class)
            ->only(['index']);

        Route::resource('electronic_payments', Treasury\ElectronicPaymentController::class)
            ->only(['index', 'show']);
        Route::get('agreement_installment_payments', [PropertyTax\AgreementInstallmentPaymentController::class, 'index'])
            ->name('agreement_installment_payments.index');

        Route::get('financiero_postings', [Treasury\FinancieroPostingController::class, 'index'])
            ->name('financiero_postings.index');
        Route::get('financiero_postings/{financiero_posting}', [Treasury\FinancieroPostingController::class, 'show'])
            ->name('financiero_postings.show');
        Route::post('financiero_postings/{financiero_posting}/retry', [Treasury\FinancieroPostingController::class, 'retry'])
            ->name('financiero_postings.retry');
        Route::post('financiero_postings/{financiero_posting}/resolve', [Treasury\FinancieroPostingController::class, 'resolve'])
            ->name('financiero_postings.resolve');

        // Industria y comercio kept in AMS: 404 while the tenant leaves it in Financiero.
        Route::middleware(EnsureTenantFeature::class.':'.TenantFeature::IcaTax->value)->group(function () {
            Route::get('ica_taxpayers', [Treasury\IcaTax\IcaTaxpayerController::class, 'index'])->name('ica_taxpayers.index');
            Route::post('ica_taxpayers', [Treasury\IcaTax\IcaTaxpayerController::class, 'store'])->name('ica_taxpayers.store');
            Route::get('ica_taxpayers/lookup', [Treasury\IcaTax\IcaTaxpayerController::class, 'lookup'])->name('ica_taxpayers.lookup');
            Route::get('ica_taxpayers/{taxpayer}', [Treasury\IcaTax\IcaTaxpayerController::class, 'show'])->name('ica_taxpayers.show');
            Route::patch('ica_taxpayers/{taxpayer}', [Treasury\IcaTax\IcaTaxpayerController::class, 'update'])->name('ica_taxpayers.update');

            Route::post('ica_declarations/preview', [Treasury\IcaTax\IcaDeclarationController::class, 'preview'])->name('ica_declarations.preview');
            Route::resource('ica_declarations', Treasury\IcaTax\IcaDeclarationController::class)
                ->parameters(['ica_declarations' => 'declaration'])
                ->only(['index', 'create', 'store', 'show', 'edit', 'update']);
            Route::post('ica_declarations/{declaration}/file', [Treasury\IcaTax\IcaDeclarationController::class, 'file'])->name('ica_declarations.file');
            Route::post('ica_declarations/{declaration}/correct', [Treasury\IcaTax\IcaDeclarationController::class, 'correct'])->name('ica_declarations.correct');
            Route::post('ica_declarations/{declaration}/annul', [Treasury\IcaTax\IcaDeclarationController::class, 'annul'])->name('ica_declarations.annul');

            Route::post('ica_declarations/{declaration}/payment_slips', [Treasury\IcaTax\IcaPaymentSlipController::class, 'store'])->name('ica_payment_slips.store');
            Route::post('ica_payment_slips/{paymentSlip}/payment', [Treasury\IcaTax\IcaPaymentSlipController::class, 'registerPayment'])->name('ica_payment_slips.register_payment');
            Route::post('ica_payment_slips/{paymentSlip}/undo_payment', [Treasury\IcaTax\IcaPaymentSlipController::class, 'undoPayment'])->name('ica_payment_slips.undo_payment');
            Route::get('ica_declarations/{declaration}/pdf', [Treasury\IcaTax\IcaDeclarationController::class, 'download'])->name('ica_declarations.download');
            Route::get('ica_payment_slips/{paymentSlip}/pdf', [Treasury\IcaTax\IcaPaymentSlipController::class, 'download'])->name('ica_payment_slips.download');

            Route::get('ica_simple_transfers', [Treasury\IcaTax\IcaSimpleRegimeTransferController::class, 'index'])->name('ica_simple_transfers.index');
            Route::post('ica_simple_transfers', [Treasury\IcaTax\IcaSimpleRegimeTransferController::class, 'store'])->name('ica_simple_transfers.store');

            Route::get('ica_portal/requests', [Treasury\IcaTax\IcaPortalAdminController::class, 'requests'])->name('ica_portal.requests');
            Route::post('ica_portal/requests/{registrationRequest}/approve', [Treasury\IcaTax\IcaPortalAdminController::class, 'approve'])->name('ica_portal.approve');
            Route::post('ica_portal/requests/{registrationRequest}/reject', [Treasury\IcaTax\IcaPortalAdminController::class, 'reject'])->name('ica_portal.reject');
            Route::post('ica_taxpayers/{taxpayer}/access_codes', [Treasury\IcaTax\IcaPortalAdminController::class, 'accessCode'])->name('ica_portal.access_codes');
            Route::post('ica_portal/representations/{representation}/revoke', [Treasury\IcaTax\IcaPortalAdminController::class, 'revoke'])->name('ica_portal.revoke');

            Route::get('ica_reports', [Treasury\IcaTax\IcaReportController::class, 'index'])->name('ica_reports.index');
            Route::get('ica_reports/non_filers', [Treasury\IcaTax\IcaReportController::class, 'nonFilers'])->name('ica_reports.non_filers');
            Route::get('ica_reports/late_payers', [Treasury\IcaTax\IcaReportController::class, 'latePayers'])->name('ica_reports.late_payers');
            Route::get('ica_reports/income_by_activity', [Treasury\IcaTax\IcaReportController::class, 'incomeByActivity'])->name('ica_reports.income_by_activity');

            Route::get('ica_tax_settings', [Treasury\IcaTax\IcaTaxSettingsController::class, 'index'])->name('ica_tax_settings.index');
            Route::post('ica_tax_settings/year_settings', [Treasury\IcaTax\IcaTaxSettingsController::class, 'upsertYearSetting'])->name('ica_tax_settings.year_settings.upsert');
            Route::post('ica_tax_settings/legacy_defaults', [Treasury\IcaTax\IcaTaxSettingsController::class, 'installLegacyDefaults'])->name('ica_tax_settings.legacy_defaults.install');
            Route::patch('ica_tax_settings/concepts/{concept}/active_toggle', [Treasury\IcaTax\IcaTaxSettingsController::class, 'toggleConcept'])->name('ica_tax_settings.concepts.active_toggle');
            Route::post('ica_tax_settings/activities', [Treasury\IcaTax\IcaTaxSettingsController::class, 'storeActivity'])->name('ica_tax_settings.activities.store');
            Route::post('ica_tax_settings/sanction_rules', [Treasury\IcaTax\IcaTaxSettingsController::class, 'storeSanctionRule'])->name('ica_tax_settings.sanction_rules.store');
            Route::post('ica_tax_settings/due_dates', [Treasury\IcaTax\IcaTaxSettingsController::class, 'storeDueDate'])->name('ica_tax_settings.due_dates.store');
            Route::delete('ica_tax_settings/due_dates/{dueDate}', [Treasury\IcaTax\IcaTaxSettingsController::class, 'destroyDueDate'])->name('ica_tax_settings.due_dates.destroy');
            Route::post('ica_tax_settings/discounts', [Treasury\IcaTax\IcaTaxSettingsController::class, 'storeDiscount'])->name('ica_tax_settings.discounts.store');
            Route::delete('ica_tax_settings/discounts/{discount}', [Treasury\IcaTax\IcaTaxSettingsController::class, 'destroyDiscount'])->name('ica_tax_settings.discounts.destroy');
        });

        Route::middleware(EnsureTenantFeature::class.':'.TenantFeature::TreasuryLedger->value)->group(function () {
            Route::get('taxpayer_accounts', [Treasury\TaxpayerAccountController::class, 'index'])
                ->name('taxpayer_accounts.index');
            Route::get('taxpayer_accounts/{taxpayer_account}', [Treasury\TaxpayerAccountController::class, 'show'])
                ->name('taxpayer_accounts.show');
        });

        Route::resource('authorized_invoices', PropertyTax\AuthorizedInvoiceController::class)
            ->withTrashed()
            ->only(['index']);

        Route::resource('forgiveness', PropertyTax\ForgivenessController::class)
            ->withTrashed()
            ->only(['index']);

        Route::resource('exemptions', PropertyTax\ExemptionController::class)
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
        Route::post('properties/{property}/invoices/{invoice}/annul', [PropertyTax\InvoiceController::class, 'annul'])
            ->withTrashed()
            ->name('properties.invoices.annul');
        Route::post('properties/{property}/invoices/{invoice}/restore', [PropertyTax\InvoiceController::class, 'restore'])
            ->withTrashed()
            ->name('properties.invoices.restore');
        Route::get('properties/{property}/invoices/{invoice}/download', [PropertyTax\InvoiceController::class, 'download'])
            ->withTrashed()
            ->name('properties.invoices.download');

        Route::resource('properties.clearance_certificates', PropertyTax\ClearanceCertificateController::class)
            ->withTrashed()
            ->only(['index', 'create', 'store', 'show']);
        Route::post('properties/{property}/clearance_certificates/{clearance_certificate}/annul', [PropertyTax\ClearanceCertificateController::class, 'annul'])
            ->withTrashed()
            ->name('properties.clearance_certificates.annul');
        Route::post('properties/{property}/clearance_certificates/{clearance_certificate}/restore', [PropertyTax\ClearanceCertificateController::class, 'restore'])
            ->withTrashed()
            ->name('properties.clearance_certificates.restore');
        Route::get('properties/{property}/clearance_certificates/{clearance_certificate}/download', [PropertyTax\ClearanceCertificateController::class, 'download'])
            ->withTrashed()
            ->name('properties.clearance_certificates.download');

        Route::resource('properties.agreements', PropertyTax\AgreementController::class)
            ->only(['index', 'create', 'store', 'show']);
        Route::post('properties/{property}/agreements/{agreement}/annul', [PropertyTax\AgreementController::class, 'annul'])
            ->name('properties.agreements.annul');
        Route::get('properties/{property}/agreements/{agreement}/download', [PropertyTax\AgreementController::class, 'download'])
            ->name('properties.agreements.download');
        Route::get('properties/{property}/agreements/{agreement}/installments/{installment}/download', [PropertyTax\AgreementController::class, 'downloadInstallment'])
            ->name('properties.agreements.installments.download');

        Route::get('properties/{property}/agreements/{agreement}/payments/create', [PropertyTax\AgreementPaymentController::class, 'create'])
            ->name('properties.agreements.payments.create');
        Route::post('properties/{property}/agreements/{agreement}/payments', [PropertyTax\AgreementPaymentController::class, 'store'])
            ->name('properties.agreements.payments.store');
        Route::post('properties/{property}/agreements/{agreement}/payments/{payment}/reverse', [PropertyTax\AgreementPaymentController::class, 'reverse'])
            ->name('properties.agreements.payments.reverse');

        Route::resource('properties.authorized_invoices', PropertyTax\AuthorizedInvoiceController::class)
            ->withTrashed()
            ->only(['index', 'create', 'store', 'show']);
        Route::post('properties/{property}/authorized_invoices/{authorized_invoice}/annul', [PropertyTax\AuthorizedInvoiceController::class, 'annul'])
            ->withTrashed()
            ->name('properties.authorized_invoices.annul');
        Route::post('properties/{property}/authorized_invoices/{authorized_invoice}/restore', [PropertyTax\AuthorizedInvoiceController::class, 'restore'])
            ->withTrashed()
            ->name('properties.authorized_invoices.restore');
        Route::get('properties/{property}/authorized_invoices/{authorized_invoice}/download', [PropertyTax\AuthorizedInvoiceController::class, 'download'])
            ->withTrashed()
            ->name('properties.authorized_invoices.download');

        Route::resource('properties.forgiveness', PropertyTax\ForgivenessController::class)
            ->withTrashed()
            ->only(['index', 'create', 'store', 'show']);
        Route::post('properties/{property}/forgiveness/{forgiveness}/annul', [PropertyTax\ForgivenessController::class, 'annul'])
            ->withTrashed()
            ->name('properties.forgiveness.annul');
        Route::post('properties/{property}/forgiveness/{forgiveness}/restore', [PropertyTax\ForgivenessController::class, 'restore'])
            ->withTrashed()
            ->name('properties.forgiveness.restore');
        Route::get('properties/{property}/forgiveness/{forgiveness}/download', [PropertyTax\ForgivenessController::class, 'download'])
            ->withTrashed()
            ->name('properties.forgiveness.download');
        Route::get('properties/{property}/forgiveness/{forgiveness}/document/download', [PropertyTax\ForgivenessController::class, 'downloadDocument'])
            ->withTrashed()
            ->name('properties.forgiveness.document.download');

        Route::resource('properties.exemptions', PropertyTax\ExemptionController::class)
            ->withTrashed()
            ->only(['index', 'create', 'store', 'show']);
        Route::post('properties/{property}/exemptions/{exemption}/annul', [PropertyTax\ExemptionController::class, 'annul'])
            ->withTrashed()
            ->name('properties.exemptions.annul');
        Route::post('properties/{property}/exemptions/{exemption}/restore', [PropertyTax\ExemptionController::class, 'restore'])
            ->withTrashed()
            ->name('properties.exemptions.restore');
        Route::get('properties/{property}/exemptions/{exemption}/download', [PropertyTax\ExemptionController::class, 'download'])
            ->withTrashed()
            ->name('properties.exemptions.download');
        Route::get('properties/{property}/exemptions/{exemption}/document/download', [PropertyTax\ExemptionController::class, 'downloadDocument'])
            ->withTrashed()
            ->name('properties.exemptions.document.download');

        Route::get('persuasive_invoices', [PropertyTax\PersuasiveInvoiceController::class, 'index'])
            ->name('persuasive_invoices.index');
        // Registered before `show` so its `{persuasive_invoice}` segment does not swallow `create`.
        Route::resource('properties.persuasive_invoices', PropertyTax\PersuasiveInvoiceController::class)
            ->only(['create', 'store'])
            ->middleware(EnsurePersuasiveInvoiceGenerationMode::class.':manual');
        Route::resource('properties.persuasive_invoices', PropertyTax\PersuasiveInvoiceController::class)
            ->withTrashed()
            ->only(['index', 'show']);
        Route::post('properties/{property}/persuasive_invoices/{persuasive_invoice}/annul', [PropertyTax\PersuasiveInvoiceController::class, 'annul'])
            ->withTrashed()
            ->name('properties.persuasive_invoices.annul');
        Route::post('properties/{property}/persuasive_invoices/{persuasive_invoice}/restore', [PropertyTax\PersuasiveInvoiceController::class, 'restore'])
            ->withTrashed()
            ->name('properties.persuasive_invoices.restore');
        Route::get('properties/{property}/persuasive_invoices/{persuasive_invoice}/download', [PropertyTax\PersuasiveInvoiceController::class, 'download'])
            ->withTrashed()
            ->name('properties.persuasive_invoices.download');
        Route::get('properties/{property}/persuasive_invoices/{persuasive_invoice}/word', [PropertyTax\PersuasiveInvoiceController::class, 'word'])
            ->withTrashed()
            ->name('properties.persuasive_invoices.word');

        // Registered before `show` so its `{persuasive_invoice_generation}` segment does not swallow `create`.
        Route::resource('persuasive_invoice_generations', PropertyTax\PersuasiveInvoiceGenerationController::class)
            ->only(['create', 'store'])
            ->middleware(EnsurePersuasiveInvoiceGenerationMode::class.':mass');
        Route::resource('persuasive_invoice_generations', PropertyTax\PersuasiveInvoiceGenerationController::class)
            ->only(['index', 'show', 'destroy']);
        Route::get('persuasive_invoice_generations/{persuasive_invoice_generation}/download-xlsx', [PropertyTax\PersuasiveInvoiceGenerationController::class, 'downloadXlsx'])
            ->name('persuasive_invoice_generations.download_xlsx');
        Route::get('persuasive_invoice_generations/{persuasive_invoice_generation}/download-bundle/{type}', [PropertyTax\PersuasiveInvoiceGenerationController::class, 'downloadBundle'])
            ->whereIn('type', ['pdf', 'zip'])
            ->name('persuasive_invoice_generations.download_bundle');
        Route::post('persuasive_invoice_generations/{persuasive_invoice_generation}/generate-documents', [PropertyTax\PersuasiveInvoiceGenerationController::class, 'generateDocuments'])
            ->middleware(EnsurePersuasiveInvoiceGenerationMode::class.':mass')
            ->name('persuasive_invoice_generations.generate_documents');
        Route::post('persuasive_invoice_generations/{persuasive_invoice_generation}/regenerate', [PropertyTax\PersuasiveInvoiceGenerationController::class, 'regenerate'])
            ->middleware(EnsurePersuasiveInvoiceGenerationMode::class.':mass')
            ->name('persuasive_invoice_generations.regenerate');

        Route::resource('mass_account_statement_generations', PropertyTax\MassAccountStatementGenerationController::class)
            ->only(['index', 'create', 'store', 'show'])
            ->parameters(['mass_account_statement_generations' => 'generation']);
        Route::get('mass_account_statement_generations/{generation}/download', [PropertyTax\MassAccountStatementGenerationController::class, 'download'])
            ->name('mass_account_statement_generations.download');

        Route::get('notifications', [PropertyTax\NotificationController::class, 'index'])
            ->name('notifications.index');

        Route::get('properties/{property}/assessments', [PropertyTax\AssessmentController::class, 'index'])
            ->name('properties.assessments.index');
        Route::get('properties/{property}/assessments/create', [PropertyTax\AssessmentController::class, 'create'])
            ->name('properties.assessments.create');
        Route::get('assessments/{assessment}', [PropertyTax\AssessmentController::class, 'show'])
            ->name('assessments.show');
        Route::get('calculation_debug', [PropertyTax\CalculationDebugController::class, 'index'])
            ->name('calculation_debug.index');
        Route::get('properties/{property}/calculation_debug', [PropertyTax\CalculationDebugController::class, 'show'])
            ->name('properties.calculation_debug');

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

            Route::resource('concepts', PropertyTax\ConceptController::class)
                ->except(['show']);
            Route::resource('concepts.rates', PropertyTax\ConceptRateController::class)
                ->shallow()
                ->except(['index', 'show']);

            Route::resource('concept_rate_filters', PropertyTax\ConceptRateFilterController::class)
                ->except(['show']);

            Route::resource('concept_caps', PropertyTax\ConceptCapController::class)
                ->except(['show']);
            Route::patch('concepts/{concept}/active_toggle', [PropertyTax\ConceptController::class, 'activeToggle'])
                ->name('concepts.active_toggle');

            Route::get('statutes/{statute}/debug', [PropertyTax\StatuteController::class, 'debug'])
                ->name('statutes.debug');
            Route::post('concept_rate_filters/{concept_rate_filter}/debug', [PropertyTax\ConceptRateFilterController::class, 'debug'])
                ->name('concept_rate_filters.debug');
            Route::post('concept_caps/{concept_cap}/debug', [PropertyTax\ConceptCapController::class, 'debug'])
                ->name('concept_caps.debug');

            Route::resource('incentive_discounts', PropertyTax\IncentiveDiscountController::class)
                ->except(['show']);
            Route::patch('incentive_discounts/{incentive_discount}/active_toggle', [PropertyTax\IncentiveDiscountController::class, 'activeToggle'])
                ->name('incentive_discounts.active_toggle');

            Route::resource('economic_destinations', PropertyTax\EconomicDestinationController::class)
                ->withTrashed()
                ->except(['show', 'destroy']);
            Route::patch('economic_destinations/{economic_destination}/trashed_toggle', [PropertyTax\EconomicDestinationController::class, 'trashedToggle'])
                ->withTrashed()
                ->name('economic_destinations.trashed_toggle');

            Route::get('persuasive_invoice_template', [PropertyTax\PersuasiveInvoiceTemplateSettingController::class, 'edit'])
                ->name('persuasive_invoice_template.edit');
            Route::patch('persuasive_invoice_template', [PropertyTax\PersuasiveInvoiceTemplateSettingController::class, 'update'])
                ->name('persuasive_invoice_template.update');

            Route::get('document_settings', [PropertyTax\DocumentSettingController::class, 'edit'])
                ->name('document_settings.edit');
            Route::patch('document_settings', [PropertyTax\DocumentSettingController::class, 'update'])
                ->name('document_settings.update');
            Route::get('document_settings/preview', [PropertyTax\DocumentSettingController::class, 'preview'])
                ->name('document_settings.preview');
        });
    });
