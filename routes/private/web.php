<?php

use Illuminate\Support\Facades\Route;

require __DIR__.'/web/auth.php';

// Modules

require __DIR__.'/web/treasury.php';
// require __DIR__.'/web/human_resources.php';

Route::get('/', fn () => redirect()->route('private.treasury.index'));
