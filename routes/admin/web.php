<?php

use App\Http\Controllers\AdminCommandRunController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ElectronicPaymentSettingController;
use App\Http\Controllers\EntityController;
use App\Http\Controllers\EntityLevelController;
use App\Http\Controllers\FinancieroBridgeController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\WelcomeController;
use App\Http\Middleware\EnsureCommandRunnerIsAvailable;
use Illuminate\Support\Facades\Route;

Route::get('/', [WelcomeController::class, 'index'])->name('welcome');

Route::prefix('admin')->group(function () {
    require __DIR__.'/auth.php';

    Route::middleware('auth:admin')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::resource('entities', EntityController::class)->except('show');
        Route::resource('entity-levels', EntityLevelController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('tenants', TenantController::class);
        Route::resource('electronic-payment-settings', ElectronicPaymentSettingController::class)->except('show');

        // Limited to the users in ADMIN_COMMAND_RUNNER_USERS when set; see config/admin.php.
        Route::middleware(EnsureCommandRunnerIsAvailable::class)->group(function () {
            Route::resource('command-runs', AdminCommandRunController::class)->only(['index', 'store', 'show']);
        });

        Route::prefix('financiero-bridge')->name('financiero-bridge.')->group(function () {
            Route::get('/', [FinancieroBridgeController::class, 'index'])->name('index');
            Route::put('{tenant}/api-token', [FinancieroBridgeController::class, 'updateApiToken'])->name('api-token');
            Route::post('{tenant}/check', [FinancieroBridgeController::class, 'checkConnectivity'])->name('check');
            Route::post('{tenant}/token', [FinancieroBridgeController::class, 'mintToken'])->name('mint-token');
        });
    });
});
