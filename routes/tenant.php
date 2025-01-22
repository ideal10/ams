<?php

use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByPath;
use App\Http\Middleware\SetTenantDefaultParameter;
use App\Http\Middleware\FinancieroAuth;
use App\Http\Controllers\UserController;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| Here you can register the tenant routes for your application.
| These routes are loaded by the TenantRouteServiceProvider.
|
| Feel free to customize them however you want. Good luck!
|
*/

Route::group([
    'prefix' => '/{tenant}',
    'middleware' => [
        'web',
        InitializeTenancyByPath::class,
        SetTenantDefaultParameter::class
    ]
], function () {
    Route::group([
        'prefix' => '/financiero',
        'middleware' => FinancieroAuth::class
    ], function () {
        Route::get('/login', fn () => inertia('Login'))->withoutMiddleware(FinancieroAuth::class)->name('login');

        Route::get('/', fn () => inertia('Index'))->name('index');

        Route::resource('users', UserController::class, ['only' => ['update']]);

        require __DIR__ . '/financiero/tesoreria.php';
        require __DIR__ . '/financiero/gestion_humana.php';
    });

    require __DIR__ . '/public.php';
});
