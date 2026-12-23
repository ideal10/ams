<?php

use App\Office\Http\Controllers\Mipg\InternalAudit\AuditPlanController;
use App\Office\Http\Controllers\Mipg\InternalAudit\AuditProgrammeController;
use App\Office\Http\Controllers\Mipg\InternalAudit\AuditUnitController;
use App\Office\Http\Controllers\Mipg\InternalAudit\InternalAuditController;
use App\Office\Http\Controllers\Mipg\InternalAudit\MyAuditController;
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

    Route::prefix('audits')->name('audits.')->group(function () {
        Route::controller(InternalAuditController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{audit}', 'show')->name('show');
            Route::put('/{audit}', 'plan')->name('plan');
            Route::put('/{audit}/team', 'team')->name('team');
            Route::post('/{audit}/declare', 'declare')->name('declare');
            Route::post('/{audit}/sign_commitment', 'signCommitment')->name('sign_commitment');
            Route::put('/{audit}/limitation', 'limitScope')->name('limit_scope');
            Route::post('/{audit}/approve_programme', 'approveProgramme')->name('approve_programme');
            Route::post('/{audit}/annul', 'annul')->name('annul');
            Route::get('/{audit}/letters/{letter}', 'letter')->whereIn('letter', ['notice', 'commitment', 'representation'])->name('letter');
        });

        Route::controller(AuditProgrammeController::class)->group(function () {
            Route::post('/{audit}/risks', 'saveRisk')->name('store_risk');
            Route::put('/{audit}/risks/{risk}', 'saveRisk')->name('update_risk');
            Route::delete('/{audit}/risks/{risk}', 'deleteRisk')->name('delete_risk');
            Route::post('/{audit}/tests', 'saveTest')->name('store_test');
            Route::put('/{audit}/tests/{test}', 'saveTest')->name('update_test');
            Route::delete('/{audit}/tests/{test}', 'deleteTest')->name('delete_test');
        });
    });

    Route::controller(MyAuditController::class)->prefix('my_audits')->name('my_audits.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{audit}', 'show')->name('show');
        Route::post('/{audit}/sign_representation', 'signRepresentation')->name('sign_representation');
        Route::get('/{audit}/letters/{letter}', 'letter')->whereIn('letter', ['notice', 'commitment', 'representation'])->name('letter');
    });
});
