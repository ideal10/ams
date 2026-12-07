<?php

use App\Office\Http\Controllers\Authorization\EntitySettingController;
use App\Office\Http\Controllers\Authorization\RoleController;
use App\Office\Http\Controllers\Authorization\StaffUserController;
use Illuminate\Support\Facades\Route;

Route::name('authorization.')->prefix('authorization')->group(function () {
    Route::resource('roles', RoleController::class)->except(['show']);

    Route::resource('users', StaffUserController::class)
        ->only(['index', 'update'])
        ->parameters(['users' => 'officeUser']);

    Route::get('entity_settings', [EntitySettingController::class, 'edit'])->name('entity_settings.edit');
    Route::patch('entity_settings', [EntitySettingController::class, 'update'])->name('entity_settings.update');
});
