<?php

use Illuminate\Support\Facades\Route;

Route::name('org.')
->prefix('org')
->middleware(['web', 'tenancy', 'organization'])
->group(function () {
    require __DIR__.'/auth.php';

    Route::get('/', fn () => to_route('org.treasury.account_statements.index'))->name('index');

    require __DIR__ . '/treasury.php';
    // require __DIR__ . '/gestion_humana.php';
});
