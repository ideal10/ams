<?php

use Illuminate\Support\Facades\Route;

Route::name('v1.')->prefix('v1')->group(function () {
    require __DIR__.'/electronic-payments.php';

    require __DIR__.'/ecollect.php';
});

require __DIR__.'/financiero.php';
