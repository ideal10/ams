<?php

use App\Office\Http\Controllers\Audit\ActivityLogController;
use Illuminate\Support\Facades\Route;

Route::name('audit.')->prefix('audit')->group(function () {
    Route::get('activity_log', [ActivityLogController::class, 'index'])->name('activity_log.index');
});
