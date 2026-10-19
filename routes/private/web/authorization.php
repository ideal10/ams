<?php

use App\Private\Http\Controllers\Authorization\RoleController;
use App\Private\Http\Controllers\Authorization\StaffUserController;
use Illuminate\Support\Facades\Route;

Route::name('authorization.')->prefix('authorization')->group(function () {
    Route::resource('roles', RoleController::class)->except(['show']);

    Route::resource('users', StaffUserController::class)
        ->only(['index', 'update'])
        ->parameters(['users' => 'privateUser']);
});
