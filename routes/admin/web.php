<?php

use App\Admin\Http\Controllers\DashboardController;
use App\Admin\Http\Controllers\ElectronicPaymentSettingController;
use App\Admin\Http\Controllers\FinancieroBridgeController;
use App\Admin\Http\Controllers\TenantController;
use App\Admin\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [WelcomeController::class, 'index'])->name('welcome');

Route::prefix('admin')->group(function () {
    require __DIR__.'/auth.php';

    Route::middleware('auth:admin')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::resource('tenants', TenantController::class);
        Route::resource('electronic-payment-settings', ElectronicPaymentSettingController::class)->except('show');

        Route::prefix('financiero-bridge')->name('financiero-bridge.')->group(function () {
            Route::get('/', [FinancieroBridgeController::class, 'index'])->name('index');
            Route::put('{tenant}/api-token', [FinancieroBridgeController::class, 'updateApiToken'])->name('api-token');
            Route::post('{tenant}/check', [FinancieroBridgeController::class, 'checkConnectivity'])->name('check');
            Route::post('{tenant}/token', [FinancieroBridgeController::class, 'mintToken'])->name('mint-token');
        });
    });
});
