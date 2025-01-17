<?php

use App\Http\Controllers\TenantController;
use App\Http\Middleware\CentralAuth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::middleware(CentralAuth::class)->group(function () {
    Route::get('/', function () {
        return inertia('Central/Index');
    });

    Route::resource('tenants', TenantController::class);
});
