<?php

use App\Office\Http\Controllers\Api\Ecollect\InvoiceQueryController;
use App\Office\Http\Controllers\Api\Ecollect\PaymentNotificationController;
use Illuminate\Support\Facades\Route;

/*
| eCollect ERP Agent (inbound): unauthenticated by design. eCollect confirmed
| directly that auth on these endpoints is optional and typically left
| unimplemented by integrators. See docs/treasury-property-tax.md
| "eCollect ERP Agent (inbound)".
|
| Loaded twice by bootstrap/app.php: under /office/api/v1 and, as a
| compatibility alias for agents still configured with the pre-rename URLs,
| under /private/api/v1.
*/

Route::prefix('ecollect')->name('ecollect.')->middleware('throttle:payment-gateways')->group(function () {
    Route::post('invoices/query', [InvoiceQueryController::class, 'store'])->name('invoices.query');
    Route::post('payments', [PaymentNotificationController::class, 'store'])->name('payments.store');
});
