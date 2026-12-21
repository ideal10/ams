<?php

use App\Enums\TenantFeature;
use App\Office\Http\Controllers\Authorization\EntitySettingController;
use App\Office\Http\Controllers\Authorization\RoleController;
use App\Office\Http\Controllers\Authorization\StaffUserController;
use App\Office\Http\Middleware\EnsureTenantFeature;
use Illuminate\Support\Facades\Route;

Route::name('authorization.')->prefix('authorization')->group(function () {
    Route::resource('roles', RoleController::class)->except(['show']);

    Route::resource('users', StaffUserController::class)
        ->only(['index', 'update'])
        ->parameters(['users' => 'officeUser']);

    // Until the tenant turns on tenant-settings, Admin edits these on the tenant form.
    Route::middleware(EnsureTenantFeature::class.':'.TenantFeature::TenantSettings->value)->group(function () {
        Route::get('entity_settings', [EntitySettingController::class, 'edit'])->name('entity_settings.edit');
        Route::patch('entity_settings', [EntitySettingController::class, 'update'])->name('entity_settings.update');
    });
});
