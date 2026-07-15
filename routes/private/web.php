<?php

use App\Private\Http\Controllers\EmbedLoginController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/web/auth.php';

Route::get('/embed/login', EmbedLoginController::class)->name('embed.login');

// Modules

Route::middleware('auth:private')->group(function () {
    require __DIR__.'/web/treasury.php';
    require __DIR__.'/web/human_resources.php';

    Route::get('/', fn () => redirect()->route('private.treasury.index'));
});
