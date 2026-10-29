<?php

use App\Private\Http\Controllers\DashboardController;
use App\Private\Http\Controllers\EmbedLoginController;
use App\Private\Http\Controllers\ModuleIndexController;
use App\Private\Http\Middleware\AuthorizeRoutePermission;
use Illuminate\Support\Facades\Route;

require __DIR__.'/web/auth.php';

Route::get('/embed/login', EmbedLoginController::class)->name('embed.login');

// Modules

Route::middleware(['auth:private', AuthorizeRoutePermission::class])->group(function () {
    require __DIR__.'/web/treasury.php';
    require __DIR__.'/web/human_resources.php';
    require __DIR__.'/web/authorization.php';
    require __DIR__.'/web/audit.php';

    Route::get('administration', ModuleIndexController::class)->name('administration.index');

    Route::get('/', [DashboardController::class, 'index'])->name('root');
});
