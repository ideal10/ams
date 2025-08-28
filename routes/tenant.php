<?php

use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use App\Http\Middleware\FinancieroAuth;
use App\Http\Controllers\UserController;
use App\Organization\Http\Controllers\Api;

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
    'middleware' => [
        'api',
        PreventAccessFromCentralDomains::class,
        InitializeTenancyBySubdomain::class,
    ]
], function () {
    Route::post('/organization/api/v1/treasury/update-payment/ecollect/{ulid}', Api\Treasury\UpdatePayment::class)
        ->name('org.api.v1.treasury.update_payment.ecollect');

    Route::get('/organization/api/v1/treasury/create-payment/ecollect', Api\Treasury\CreatePayment::class)
        ->name('org.api.v1.treasury.create_payment.ecollect');
});

Route::group([
    'middleware' => [
        'web',
        PreventAccessFromCentralDomains::class,
        InitializeTenancyBySubdomain::class,
    ]
], function () {
    Route::group([
        'prefix' => '/financiero',
        'middleware' => FinancieroAuth::class
    ], function () {
        Route::get('/login', fn () => inertia('Login'))->withoutMiddleware(FinancieroAuth::class)->name('login');

        Route::get('/', fn () => inertia('Index'))->name('index');

        Route::resource('users', UserController::class)->only('update');

        require __DIR__ . '/financiero/tesoreria.php';
        require __DIR__ . '/financiero/gestion_humana.php';
    });

    require __DIR__ . '/public.php';
});
