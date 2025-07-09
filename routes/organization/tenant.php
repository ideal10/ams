<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::name('organization.')
->prefix('org')
->middleware(['web', 'tenancy', 'organization'])
->group(function () {
    Route::get('/login', fn () => Inertia::render('Login'))->name('login');

    Route::get('/', fn () => Inertia::render('Index'))->name('index');

    require __DIR__ . '/tesoreria.php';
    require __DIR__ . '/gestion_humana.php';
});
