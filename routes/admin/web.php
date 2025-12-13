<?php

use App\Admin\Http\Controllers\DashboardController;
use App\Admin\Http\Controllers\TenantController;
use App\Admin\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::name('admin.')->group(function () {
    Route::get('/', [WelcomeController::class, 'index'])->name('welcome');

    Route::prefix('admin')->group(function () {
        require __DIR__.'/auth.php';

        Route::middleware('auth.admin')->group(function () {
            Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

            Route::resource('tenants', TenantController::class);
        });
    });
});
