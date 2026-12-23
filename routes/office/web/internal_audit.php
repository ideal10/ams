<?php

use App\Office\Http\Controllers\Mipg\InternalAudit\AuditExecutionController;
use App\Office\Http\Controllers\Mipg\InternalAudit\AuditFindingController;
use App\Office\Http\Controllers\Mipg\InternalAudit\AuditPlanController;
use App\Office\Http\Controllers\Mipg\InternalAudit\AuditProgrammeController;
use App\Office\Http\Controllers\Mipg\InternalAudit\AuditReportController;
use App\Office\Http\Controllers\Mipg\InternalAudit\AuditUnitController;
use App\Office\Http\Controllers\Mipg\InternalAudit\ImprovementPlanController;
use App\Office\Http\Controllers\Mipg\InternalAudit\InternalAuditController;
use App\Office\Http\Controllers\Mipg\InternalAudit\LegalReportController;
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

        Route::controller(AuditExecutionController::class)->group(function () {
            Route::post('/{audit}/requests', 'saveRequest')->name('store_request');
            Route::put('/{audit}/requests/{information}', 'saveRequest')->name('update_request');
            Route::delete('/{audit}/requests/{information}', 'deleteRequest')->name('delete_request');
            Route::post('/{audit}/requests/{information}/review', 'reviewRequest')->name('review_request');
            Route::put('/{audit}/tests/{test}/paper', 'savePaper')->name('save_paper');
            Route::post('/{audit}/tests/{test}/finish', 'finishPaper')->name('finish_paper');
            Route::post('/{audit}/tests/{test}/review', 'reviewPaper')->name('review_paper');
            Route::post('/{audit}/documents', 'attach')->name('attach');
            Route::get('/{audit}/documents/{document}', 'document')->name('document');
            Route::delete('/{audit}/documents/{document}', 'deleteDocument')->name('delete_document');
        });

        Route::controller(AuditFindingController::class)->group(function () {
            Route::post('/{audit}/findings', 'save')->name('store_finding');
            Route::put('/{audit}/findings/{finding}', 'save')->name('update_finding');
            Route::delete('/{audit}/findings/{finding}', 'delete')->name('delete_finding');
            Route::post('/{audit}/findings/{finding}/decide', 'decide')->name('decide_finding');
            Route::post('/{audit}/communicate', 'communicate')->name('communicate');
        });

        Route::controller(AuditReportController::class)->group(function () {
            Route::put('/{audit}/report', 'save')->name('save_report');
            Route::post('/{audit}/report/issue', 'issue')->name('issue_report');
            Route::post('/{audit}/report/correct', 'correct')->name('correct_report');
            Route::get('/{audit}/report/{version}/{kind}', 'pdf')->whereNumber('version')->whereIn('kind', ['executive', 'detailed'])->name('report');
        });
    });

    Route::controller(ImprovementPlanController::class)->group(function () {
        Route::prefix('improvement_plans')->name('improvement_plans.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/excel', 'excel')->name('excel');
            Route::post('/', 'store')->name('store');
            Route::put('/{plan}', 'update')->name('update');
            Route::post('/{plan}/opinion', 'opinion')->name('opinion');
            Route::post('/{plan}/send_back', 'sendBack')->name('send_back');
            Route::post('/{plan}/approve', 'approve')->name('approve');
            Route::post('/{plan}/actions/{action}/verify', 'verify')->name('verify');
            Route::post('/{plan}/actions/{action}/return', 'returnAction')->name('return_action');
            Route::post('/{plan}/actions/{action}/decide_change', 'decideChange')->name('decide_change');
        });

        // What its unit does, also from Mis Auditorías.
        foreach (['improvement_plans', 'my_plans'] as $area) {
            Route::prefix($area)->name($area.'.')->group(function () {
                Route::get('/{plan}', 'show')->name('show');
                Route::get('/{plan}/pdf', 'pdf')->name('pdf');
                Route::get('/{plan}/documents/{document}', 'document')->name('document');
                Route::post('/{plan}/submit', 'submit')->name('submit');
                Route::post('/{plan}/actions', 'saveAction')->name('store_action');
                Route::put('/{plan}/actions/{action}', 'saveAction')->name('update_action');
                Route::delete('/{plan}/actions/{action}', 'deleteAction')->name('delete_action');
                Route::post('/{plan}/actions/{action}/report', 'report')->name('report');
                Route::post('/{plan}/actions/{action}/request_change', 'requestChange')->name('request_change');
            });
        }
    });

    Route::get('/my_employees', [ProcessController::class, 'employees'])->name('my_plans.employees');

    Route::controller(LegalReportController::class)->prefix('legal_reports')->name('legal_reports.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/excel', 'excel')->name('excel');
        Route::post('/plan', 'plan')->name('plan');
        Route::post('/kinds', 'storeKind')->name('store_kind');
        Route::put('/kinds/{kind}', 'updateKind')->name('update_kind');
        Route::post('/', 'store')->name('store');
        Route::put('/{report}', 'update')->name('update');
        Route::delete('/{report}', 'destroy')->name('destroy');
        Route::post('/{report}/deliver', 'deliver')->name('deliver');
        Route::post('/{report}/reopen', 'reopen')->name('reopen');
        Route::get('/{report}/documents/{document}', 'document')->name('document');
    });

    Route::controller(MyAuditController::class)->prefix('my_audits')->name('my_audits.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{audit}', 'show')->name('show');
        Route::post('/{audit}/sign_representation', 'signRepresentation')->name('sign_representation');
        Route::post('/{audit}/requests/{information}/answer', 'answerRequest')->name('answer_request');
        Route::post('/{audit}/findings/{finding}/respond', 'respond')->name('respond_finding');
        Route::post('/{audit}/plan', 'openPlan')->name('open_plan');
        Route::get('/{audit}/report/{version}/{kind}', 'report')->whereNumber('version')->whereIn('kind', ['executive', 'detailed'])->name('report');
        Route::get('/{audit}/documents/{document}', 'document')->name('document');
        Route::get('/{audit}/letters/{letter}', 'letter')->whereIn('letter', ['notice', 'commitment', 'representation'])->name('letter');
    });
});
