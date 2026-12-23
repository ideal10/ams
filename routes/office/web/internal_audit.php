<?php

use App\Office\Http\Controllers\Mipg\InternalAudit\AuditPlanController;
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

    Route::controller(AuditPlanController::class)->prefix('plans')->name('plans.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{plan}', 'show')->name('show');
        Route::put('/{plan}', 'describe')->name('describe');
        Route::put('/{plan}/priorities', 'prioritize')->name('prioritize');
        Route::put('/{plan}/capacity', 'capacity')->name('capacity');
        Route::post('/{plan}/activities', 'storeActivity')->name('store_activity');
        Route::put('/{plan}/activities/{activity}', 'updateActivity')->name('update_activity');
        Route::post('/{plan}/activities/{activity}/remove', 'removeActivity')->name('remove_activity');
        Route::post('/{plan}/activities/{activity}/finish', 'finishActivity')->name('finish_activity');
        Route::post('/{plan}/approve', 'approve')->name('approve');
        Route::post('/{plan}/approve_changes', 'approveChanges')->name('approve_changes');
        Route::get('/{plan}/pdf', 'pdf')->name('pdf');
        Route::get('/{plan}/excel', 'excel')->name('excel');
    });
});
