<?php

use App\Office\Http\Controllers\DashboardController;
use App\Office\Http\Controllers\EmbedLoginController;
use App\Office\Http\Controllers\ModuleIndexController;
use App\Office\Http\Middleware\AuthorizeRoutePermission;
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
