<?php

use App\Admin\Http\Controllers\DashboardController;
use App\Admin\Http\Controllers\ElectronicPaymentSettingController;
use App\Admin\Http\Controllers\FinancieroBridgeController;
use App\Admin\Http\Controllers\PropertyHealthController;
use App\Admin\Http\Controllers\TenantController;
use App\Admin\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [WelcomeController::class, 'index'])->name('welcome');

Route::prefix('admin')->group(function () {
    require __DIR__.'/auth.php';

    Route::middleware('auth:admin')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::prefix('tenants/{tenant}/property-health')->name('property-health.')->group(function () {
            Route::get('/', [PropertyHealthController::class, 'index'])->name('index');
            Route::get('checks/{check}', [PropertyHealthController::class, 'showCheck'])->name('checks.show');
            Route::get('checks/{check}/count', [PropertyHealthController::class, 'count'])->name('checks.count');
            Route::get('checks/{check}/proposals', [PropertyHealthController::class, 'proposals'])->name('checks.proposals');
            Route::post('checks/{check}/preview', [PropertyHealthController::class, 'preview'])->name('checks.preview');
            Route::post('checks/{check}/apply', [PropertyHealthController::class, 'apply'])->name('checks.apply');
            Route::post('checks/{check}/dismissals', [PropertyHealthController::class, 'dismiss'])->name('checks.dismiss');
            Route::delete('checks/{check}/dismissals', [PropertyHealthController::class, 'restoreDismissed'])->name('checks.restore');
            Route::get('runs', [PropertyHealthController::class, 'runs'])->name('runs.index');
            Route::get('runs/{run}', [PropertyHealthController::class, 'showRun'])->name('runs.show');
            Route::post('runs/{run}/revert', [PropertyHealthController::class, 'revert'])->name('runs.revert');
        });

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
