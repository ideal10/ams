<?php

use App\Office\Http\Controllers\Api\EcollectWebhookController;
use App\Office\Http\Controllers\Api\WompiWebhookController;
use Illuminate\Support\Facades\Route;
use Tighten\Ziggy\Ziggy;

Route::name('v1.')->prefix('v1')->group(function () {
    Route::get('ziggy', fn () => response()->json(new Ziggy))->name('ziggy');

    Route::prefix('electronic-payments')->name('electronic-payments.')->middleware('throttle:payment-gateways')->group(function () {
        Route::post('ecollect/{electronicPayment}/webhook', EcollectWebhookController::class)->name('ecollect.webhook');
        Route::post('wompi/{electronicPayment}/webhook', WompiWebhookController::class)->name('wompi.webhook');
    });

    require __DIR__.'/ecollect.php';
});

require __DIR__.'/financiero.php';
