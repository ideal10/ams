<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ElectronicPaymentSettingController;
use App\Http\Controllers\EntityController;
use App\Http\Controllers\EntityLevelController;
use App\Http\Controllers\FinancieroBridgeController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [WelcomeController::class, 'index'])->name('welcome');

Route::prefix('admin')->group(function () {
    require __DIR__.'/auth.php';

    Route::middleware('auth:admin')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::resource('entities', EntityController::class)->except('show');
        Route::resource('entity-levels', EntityLevelController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('tenants', TenantController::class);
        // Payment settings live in each tenant's database, so the ones that
        // already exist are addressed through their tenant.
        Route::resource('electronic-payment-settings', ElectronicPaymentSettingController::class)->only(['index', 'create', 'store']);
        Route::prefix('tenants/{tenant}/electronic-payment-settings/{setting}')->name('electronic-payment-settings.')->whereNumber('setting')->group(function () {
            Route::get('edit', [ElectronicPaymentSettingController::class, 'edit'])->name('edit');
            Route::put('/', [ElectronicPaymentSettingController::class, 'update'])->name('update');
            Route::delete('/', [ElectronicPaymentSettingController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('financiero-bridge')->name('financiero-bridge.')->group(function () {
            Route::get('/', [FinancieroBridgeController::class, 'index'])->name('index');
            Route::put('{tenant}/api-token', [FinancieroBridgeController::class, 'updateApiToken'])->name('api-token');
            Route::post('{tenant}/check', [FinancieroBridgeController::class, 'checkConnectivity'])->name('check');
            Route::post('{tenant}/token', [FinancieroBridgeController::class, 'mintToken'])->name('mint-token');
        });
    });
});
