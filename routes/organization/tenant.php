<?php
/*
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use App\Http\Controllers\UserController;
use App\Http\Middleware\OrganizationAuth;
use Inertia\Inertia;

Route::name('organization.')
->prefix('organization')
->middleware([
    'web',
    PreventAccessFromCentralDomains::class,
    InitializeTenancyBySubdomain::class,
])
->group(function () {
    Route::get('/login', fn () => Inertia::render('Login'))->withoutMiddleware(OrganizationAuth::class)->name('login');

    Route::get('/', fn () => Inertia::render('Index'))->name('index');

    Route::resource('users', UserController::class)->only('update');

    require __DIR__ . '/tesoreria.php';
    require __DIR__ . '/gestion_humana.php';
});
*/
