<?php

use App\Http\Middleware\EnsureFinancieroPrincipalBelongsToTenant;
use App\Private\Http\Controllers\Api\Ecollect\InvoiceQueryController;
use App\Private\Http\Controllers\Api\Ecollect\PaymentNotificationController;
use App\Private\Http\Controllers\Api\EcollectWebhookController;
use App\Private\Http\Controllers\Api\Financiero\EmbedTokenController;
use App\Private\Http\Controllers\Api\Financiero\HealthController;
use App\Private\Http\Controllers\Api\Financiero\HumanResources\PayrollOperatorSettingController;
use App\Private\Http\Controllers\Api\Financiero\HumanResources\RawPayrollSheetController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\AccountStatementController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\AgreementController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\AgreementPaymentController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\AgreementPaymentReadController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\AssessmentController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\AuthorizedInvoiceController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\ConceptController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\DocumentController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\ExogenaReportController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\InvoiceController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\PaymentReceiptController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\PropertyDebtController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\PropertyDirectoryController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\PropertyOwnerController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\PropertySearchController;
use App\Private\Http\Controllers\Api\Financiero\PropertyTax\SettlementReadController;
use App\Private\Http\Controllers\Api\WompiWebhookController;
use App\Private\Http\Middleware\SerializeMoneyAsWholeUnits;
use Illuminate\Support\Facades\Route;
use Tighten\Ziggy\Ziggy;

Route::name('v1.')->prefix('v1')->group(function () {
    Route::get('ziggy', fn () => response()->json(new Ziggy))->name('ziggy');

    Route::prefix('electronic-payments')->name('electronic-payments.')->middleware('throttle:payment-gateways')->group(function () {
        Route::post('ecollect/{electronicPayment}/webhook', EcollectWebhookController::class)->name('ecollect.webhook');
        Route::post('wompi/{electronicPayment}/webhook', WompiWebhookController::class)->name('wompi.webhook');
    });

    // eCollect ERP Agent (inbound): unauthenticated by design — eCollect
    // confirmed directly that auth on these endpoints is optional and
    // typically left unimplemented by integrators. See
    // docs/treasury-property-tax.md "eCollect ERP Agent (inbound)".
    Route::prefix('ecollect')->name('ecollect.')->middleware('throttle:payment-gateways')->group(function () {
        Route::post('invoices/query', [InvoiceQueryController::class, 'store'])->name('invoices.query');
        Route::post('payments', [PaymentNotificationController::class, 'store'])->name('payments.store');
    });
});

// financiero bridge: server-to-server API consumed by the legacy financiero
// application, replacing its previous direct tenant-database access.
Route::name('financiero.')->prefix('financiero')->middleware(['auth:financiero_service', EnsureFinancieroPrincipalBelongsToTenant::class, SerializeMoneyAsWholeUnits::class, 'throttle:financiero-api'])->group(function () {
    Route::get('health', [HealthController::class, 'show'])->name('health.show');
    Route::post('embed-tokens', [EmbedTokenController::class, 'store'])->name('embed-tokens.store');

    Route::prefix('property-tax')->name('property-tax.')->group(function () {
        Route::get('properties', [PropertySearchController::class, 'index'])->name('properties.index');
        Route::get('properties/bulk-assessments', [PropertySearchController::class, 'bulkAssessments'])->name('properties.bulk_assessments');
        Route::get('properties/lookup', [PropertySearchController::class, 'lookup'])->name('properties.lookup');
        Route::get('account-statements', [AccountStatementController::class, 'index'])->name('account-statements.index');
        Route::get('account-statements/{consecutive}', [AccountStatementController::class, 'show'])->name('account-statements.show');
        Route::get('properties/{property}/assessments', [AssessmentController::class, 'index'])->name('assessments.index');
        Route::get('properties/{property}/owners', [PropertyOwnerController::class, 'index'])->name('owners.index');
        Route::delete('invoices/{consecutive}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
        Route::post('payment-receipts', [PaymentReceiptController::class, 'store'])->name('payment-receipts.store');
        Route::delete('payment-receipts/{consecutive}', [PaymentReceiptController::class, 'destroy'])->name('payment-receipts.destroy');
        Route::delete('invoices/{invoiceConsecutive}/payment-receipt', [PaymentReceiptController::class, 'destroyForInvoice'])->name('payment-receipts.destroy_for_invoice');
        Route::post('authorized-invoices', [AuthorizedInvoiceController::class, 'store'])->name('authorized-invoices.store');
        Route::post('agreements', [AgreementController::class, 'store'])->name('agreements.store');
        Route::get('agreements/{consecutive}', [AgreementController::class, 'show'])->name('agreements.show');
        Route::post('agreements/{consecutive}/annul', [AgreementController::class, 'annul'])->name('agreements.annul');
        Route::post('agreement-payments', [AgreementPaymentController::class, 'store'])->name('agreement-payments.store');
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
