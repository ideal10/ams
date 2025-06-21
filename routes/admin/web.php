<?php

use App\Admin\Http\Controllers\DashboardController;
use App\Admin\Http\Controllers\TenantController;
use Illuminate\Support\Facades\Route;

Route::name('admin.')->group(function () {
    //Route::middleware('auth:admin')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::resource('tenants', TenantController::class)->except(['show']);
    //});
});
