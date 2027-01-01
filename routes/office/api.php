<?php

use Illuminate\Support\Facades\Route;
use Tighten\Ziggy\Ziggy;

Route::name('v1.')->prefix('v1')->group(function () {
    Route::get('ziggy', fn () => response()->json(new Ziggy))->name('ziggy');

    require __DIR__.'/electronic-payments.php';

    require __DIR__.'/ecollect.php';
});

require __DIR__.'/financiero.php';
