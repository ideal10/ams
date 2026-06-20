<?php

use App\Private\Http\Controllers\Api\ElectronicPaymentWebhookController;
use Illuminate\Support\Facades\Route;
use Tighten\Ziggy\Ziggy;

Route::name('v1.')->prefix('v1')->group(function () {
    Route::get('ziggy', fn () => response()->json(new Ziggy))->name('ziggy');

    Route::post('electronic-payments/webhook', ElectronicPaymentWebhookController::class)->name('electronic-payments.webhook');

    Route::middleware('private.auth:api')->group(function () {
        //
    });
});
