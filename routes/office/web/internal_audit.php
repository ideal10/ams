<?php

use App\Office\Http\Controllers\Mipg\InternalAudit\AuditUnitController;
use App\Office\Http\Controllers\Mipg\Processes\ProcessController;
use Illuminate\Support\Facades\Route;

/*
 * The internal audit (MECI) and the processes it audits. Loaded by mipg.php,
 * behind the `internal-audit` feature.
 */
Route::controller(ProcessController::class)->prefix('processes')->name('processes.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('/employees', 'employees')->name('employees');
    Route::post('/bring', 'bring')->name('bring');
    Route::put('/{process}', 'update')->name('update');
});

Route::prefix('internal_audit')->name('internal_audit.')->group(function () {
    Route::controller(AuditUnitController::class)->prefix('units')->name('units.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/processes', 'addProcesses')->name('add_processes');
        Route::put('/{unit}', 'update')->name('update');
    });
});
