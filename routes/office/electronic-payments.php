<?php

use App\Office\Http\Controllers\Api\EcollectWebhookController;
use App\Office\Http\Controllers\Api\WompiWebhookController;
use Illuminate\Support\Facades\Route;

/*
 | Payment confirmations from the gateways. Also served under private/api/v1:
 | a payment started before the rename keeps confirming on that address.
 */
Route::prefix('electronic-payments')->name('electronic-payments.')->middleware('throttle:payment-gateways')->group(function () {
    Route::post('ecollect/{electronicPayment}/webhook', EcollectWebhookController::class)->name('ecollect.webhook');
    Route::post('wompi/{electronicPayment}/webhook', WompiWebhookController::class)->name('wompi.webhook');
});
