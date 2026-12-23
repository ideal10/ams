<?php

use App\Enums\TenantFeature;
use App\Office\Http\Controllers\DashboardController;
use App\Office\Http\Controllers\EmbedLoginController;
use App\Office\Http\Controllers\ModuleIndexController;
use App\Office\Http\Middleware\AuthorizeRoutePermission;
use App\Office\Http\Middleware\EnsureTenantFeature;
use Illuminate\Support\Facades\Route;

require __DIR__.'/web/auth.php';

Route::get('/embed/login', EmbedLoginController::class)->name('embed.login');

// Modules

// Document management is all there is in MIPG, so its feature covers the module's index too.
// It is checked before the permissions: turned off, the module answers 404 to everyone.
Route::middleware(['auth:office', EnsureTenantFeature::class.':'.TenantFeature::DocumentManagement->value, AuthorizeRoutePermission::class])
    ->group(__DIR__.'/web/mipg.php');

Route::middleware(['auth:office', AuthorizeRoutePermission::class])->group(function () {
    require __DIR__.'/web/treasury.php';
    require __DIR__.'/web/human_resources.php';
    require __DIR__.'/web/authorization.php';
    require __DIR__.'/web/audit.php';

    Route::get('administration', ModuleIndexController::class)->name('administration.index');

    Route::get('/', [DashboardController::class, 'index'])->name('root');
});
