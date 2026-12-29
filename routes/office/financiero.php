<?php

use App\Http\Middleware\EnsureFinancieroPrincipalBelongsToTenant;
use App\Http\Middleware\LimitFinancieroTokenAttempts;
use App\Office\Http\Controllers\Api\Financiero\Content\HelpController;
use App\Office\Http\Controllers\Api\Financiero\Content\PublicationController;
use App\Office\Http\Controllers\Api\Financiero\EmbedTokenController;
use App\Office\Http\Controllers\Api\Financiero\HealthController;
use App\Office\Http\Controllers\Api\Financiero\HumanResources\PayrollOperatorSettingController;
use App\Office\Http\Controllers\Api\Financiero\HumanResources\RawPayrollSheetController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\AccountStatementController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\AgreementController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\AgreementPaymentController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\AgreementPaymentReadController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\AssessmentController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\AuthorizedInvoiceController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\ConceptController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\DocumentController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\ExogenaReportController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\InvoiceController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\PaymentReceiptController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\PropertyDebtController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\PropertyDirectoryController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\PropertyOwnerController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\PropertySearchController;
use App\Office\Http\Controllers\Api\Financiero\PropertyTax\SettlementReadController;
use App\Office\Http\Middleware\SerializeMoneyAsWholeUnits;
use App\Office\Http\Middleware\ShareBridgeCorrelationId;
use Illuminate\Support\Facades\Route;

/*
| financiero bridge: server-to-server API consumed by the legacy financiero
| application, replacing its previous direct tenant-database access.
|
| Loaded twice: under /office/api through api.php and, by bootstrap/app.php,
| under /private/api as a compatibility alias for Financiero releases that
| still call the pre-rename URLs.
*/

Route::name('financiero.')->prefix('financiero')->middleware([ShareBridgeCorrelationId::class, LimitFinancieroTokenAttempts::class, 'auth:financiero_service', EnsureFinancieroPrincipalBelongsToTenant::class, SerializeMoneyAsWholeUnits::class, 'throttle:financiero-api'])->group(function () {
    Route::get('health', [HealthController::class, 'show'])->name('health.show');
    Route::post('embed-tokens', [EmbedTokenController::class, 'store'])->name('embed-tokens.store');

    // What Ideal 10 writes in the Admin for every Financiero (central content).
    Route::prefix('content')->name('content.')->group(function () {
        Route::get('help/modules', [HelpController::class, 'modules'])->name('help.modules');
        Route::get('help/articles/{slug}', [HelpController::class, 'article'])->name('help.articles.show');
        Route::get('help/search', [HelpController::class, 'search'])->name('help.search');
        Route::get('publications', [PublicationController::class, 'index'])->name('publications.index');
        Route::get('publications/{id}', [PublicationController::class, 'show'])->whereNumber('id')->name('publications.show');
    });

    Route::prefix('property-tax')->name('property-tax.')->group(function () {
        Route::get('properties', [PropertySearchController::class, 'index'])->name('properties.index');
        Route::get('properties/bulk-assessments', [PropertySearchController::class, 'bulkAssessments'])->name('properties.bulk_assessments');
        Route::get('properties/lookup', [PropertySearchController::class, 'lookup'])->name('properties.lookup');
        Route::get('account-statements', [AccountStatementController::class, 'index'])->name('account-statements.index');
        Route::get('account-statements/{consecutive}', [AccountStatementController::class, 'show'])->name('account-statements.show');
        Route::get('properties/{property}/assessments', [AssessmentController::class, 'index'])->name('assessments.index');
        Route::get('properties/{property}/owners', [PropertyOwnerController::class, 'index'])->name('owners.index');
        Route::post('invoice-annulments', [InvoiceController::class, 'annul'])->name('invoices.annul');
        Route::delete('invoices/{consecutive}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
        Route::post('payment-receipts', [PaymentReceiptController::class, 'store'])->name('payment-receipts.store');
        Route::post('payment-receipt-reversals', [PaymentReceiptController::class, 'reverse'])->name('payment-receipts.reverse');
        Route::delete('payment-receipts/{consecutive}', [PaymentReceiptController::class, 'destroy'])->name('payment-receipts.destroy');
        Route::delete('invoices/{invoiceConsecutive}/payment-receipt', [PaymentReceiptController::class, 'destroyForInvoice'])->name('payment-receipts.destroy_for_invoice');
        Route::post('authorized-invoices', [AuthorizedInvoiceController::class, 'store'])->name('authorized-invoices.store');
        Route::post('agreements', [AgreementController::class, 'store'])->name('agreements.store');
        Route::get('agreements/{consecutive}', [AgreementController::class, 'show'])->name('agreements.show');
        Route::post('agreements/{consecutive}/annul', [AgreementController::class, 'annul'])->name('agreements.annul');
        Route::post('agreement-payments', [AgreementPaymentController::class, 'store'])->name('agreement-payments.store');
        Route::post('agreement-payment-reversals', [AgreementPaymentController::class, 'reverse'])->name('agreement-payments.reverse');
        Route::delete('agreement-payments/{consecutive}', [AgreementPaymentController::class, 'destroy'])->name('agreement-payments.destroy');
        Route::get('exogena-1476', [ExogenaReportController::class, 'index'])->name('exogena-1476.index');
        Route::get('concepts/environmental', [ConceptController::class, 'environmental'])->name('concepts.environmental');

        // Read routes that replace financiero's tesoliquidapredial mirror and gen-1 tables.
        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::post('documents/lookup', [DocumentController::class, 'lookup'])->name('documents.lookup');
        Route::get('documents/{consecutive}', [DocumentController::class, 'show'])->whereNumber('consecutive')->name('documents.show');
        Route::get('agreement-payments', [AgreementPaymentReadController::class, 'index'])->name('agreement-payments.index');
        Route::post('agreement-payments/lookup', [AgreementPaymentReadController::class, 'lookup'])->name('agreement-payments.lookup');
        Route::get('property-debt', [PropertyDebtController::class, 'show'])->name('property-debt.show');
        Route::get('property-debts', [PropertyDebtController::class, 'index'])->name('property-debts.index');
        Route::get('property-directory', [PropertyDirectoryController::class, 'index'])->name('property-directory.index');
        Route::post('property-directory/lookup', [PropertyDirectoryController::class, 'lookup'])->name('property-directory.lookup');
        Route::get('property-directory/history', [PropertyDirectoryController::class, 'history'])->name('property-directory.history');
        Route::get('settlements', [SettlementReadController::class, 'index'])->name('settlements.index');
    });

    Route::prefix('payroll')->name('payroll.')->group(function () {
        Route::get('operator-setting', [PayrollOperatorSettingController::class, 'show'])->name('operator-setting.show');
        Route::put('operator-setting', [PayrollOperatorSettingController::class, 'update'])->name('operator-setting.update');
        Route::get('raw-sheets', [RawPayrollSheetController::class, 'show'])->name('raw-sheets.show');
    });
});
