<?php

use App\Enums\TenantFeature;
use App\Office\Http\Controllers\Mipg\DocumentManagement\ArchiveEliminationController;
use App\Office\Http\Controllers\Mipg\DocumentManagement\ArchiveFileController;
use App\Office\Http\Controllers\Mipg\DocumentManagement\ArchiveLoanController;
use App\Office\Http\Controllers\Mipg\DocumentManagement\ArchiveLocationController;
use App\Office\Http\Controllers\Mipg\DocumentManagement\ArchiveTransferController;
use App\Office\Http\Controllers\Mipg\DocumentManagement\CentralArchiveController;
use App\Office\Http\Controllers\Mipg\DocumentManagement\DocumentInventoryController;
use App\Office\Http\Controllers\Mipg\DocumentManagement\RetentionScheduleController;
use App\Office\Http\Controllers\Mipg\Processes\ProcessController;
use App\Office\Http\Controllers\Mipg\Processes\ProcessMapController;
use App\Office\Http\Controllers\Mipg\QualityDocuments\QualityDocumentController;
use App\Office\Http\Controllers\Mipg\QualityDocuments\QualityDocumentTypeController;
use App\Office\Http\Controllers\ModuleIndexController;
use App\Office\Http\Middleware\AuthorizeRoutePermission;
use App\Office\Http\Middleware\EnsureTenantFeature;
use Illuminate\Support\Facades\Route;

$behind = fn (TenantFeature ...$features): array => [EnsureTenantFeature::class.':'.implode(',', array_column($features, 'value')), AuthorizeRoutePermission::class];

Route::prefix('mipg')->name('mipg.')->group(function () use ($behind) {
    Route::get('/', ModuleIndexController::class)->middleware($behind(TenantFeature::DocumentManagement, TenantFeature::InternalAudit, TenantFeature::QualityDocuments))->name('index');

    Route::prefix('document_management')->middleware($behind(TenantFeature::DocumentManagement))->name('document_management.')->group(function () {
        Route::controller(RetentionScheduleController::class)->prefix('retention_schedules')->name('retention_schedules.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/template', 'template')->name('template');
            Route::post('/read_template', 'readTemplate')->name('read_template');
            Route::get('/{retention_schedule}', 'show')->name('show');
            Route::put('/{retention_schedule}', 'update')->name('update');
            Route::delete('/{retention_schedule}', 'destroy')->name('destroy');
            Route::post('/{retention_schedule}/activate', 'activate')->name('activate');
            Route::post('/{retention_schedule}/register', 'register')->name('register');
            Route::post('/{retention_schedule}/duplicate', 'duplicate')->name('duplicate');
            Route::get('/{retention_schedule}/excel', 'excel')->name('excel');
            Route::get('/{retention_schedule}/pdf', 'pdf')->name('pdf');
            Route::get('/{retention_schedule}/chart', 'chart')->name('chart');
        });

        Route::controller(ArchiveLocationController::class)->prefix('locations')->name('locations.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{location}', 'show')->name('show');
            Route::put('/{location}', 'update')->name('update');
            Route::put('/{location}/active_toggle', 'activeToggle')->name('active_toggle');
        });

        Route::controller(ArchiveFileController::class)->prefix('archive_files')->name('archive_files.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/parties', 'parties')->name('parties');
            Route::get('/employees', 'employees')->name('employees');
            Route::get('/{file}', 'show')->name('show');
            Route::put('/{file}', 'update')->name('update');
            Route::post('/{file}/documents', 'addDocuments')->name('add_documents');
            Route::get('/{file}/documents/{document}', 'document')->name('document');
            Route::post('/{file}/documents/{document}/withdraw', 'withdraw')->name('withdraw');
            Route::get('/{file}/closing_options', 'closingOptions')->name('closing_options');
            Route::post('/{file}/close', 'close')->name('close');
            Route::post('/{file}/reopen', 'reopen')->name('reopen');
            Route::post('/{file}/locate', 'locate')->name('locate');
            Route::post('/{file}/grant', 'grant')->name('grant');
            Route::post('/{file}/revoke', 'revoke')->name('revoke');
            Route::get('/{file}/control_sheet', 'controlSheet')->name('control_sheet');
            Route::get('/{file}/document_index', 'documentIndex')->name('document_index');
            Route::get('/{file}/label', 'label')->name('label');
        });

        Route::controller(CentralArchiveController::class)->prefix('central_archive')->name('central_archive.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{location}/files', 'files')->name('files');
            Route::get('/{location}/label', 'label')->name('label');
        });

        Route::controller(DocumentInventoryController::class)->prefix('inventory')->name('inventory.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/pdf', 'pdf')->name('pdf');
            Route::get('/excel', 'excel')->name('excel');
        });

        Route::controller(ArchiveLoanController::class)->prefix('loans')->name('loans.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/options', 'options')->name('options');
            Route::get('/files', 'files')->name('files');
            Route::post('/', 'store')->name('store');
            Route::post('/{loan}/deliver', 'deliver')->name('deliver');
            Route::post('/{loan}/receive', 'receive')->name('receive');
            Route::post('/{loan}/reject', 'reject')->name('reject');
            Route::post('/{loan}/withdraw', 'withdraw')->name('withdraw');
            Route::get('/{loan}/pdf', 'pdf')->name('pdf');
        });

        Route::controller(ArchiveTransferController::class)->prefix('transfers')->name('transfers.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::get('/candidates', 'candidates')->name('candidates');
            Route::post('/', 'store')->name('store');
            Route::get('/{transfer}', 'show')->name('show');
            Route::post('/{transfer}/receive', 'receive')->name('receive');
            Route::post('/{transfer}/annul', 'annul')->name('annul');
            Route::get('/{transfer}/record', 'record')->name('record');
            Route::get('/{transfer}/inventory', 'inventory')->name('inventory');
        });

        Route::controller(ArchiveEliminationController::class)->prefix('eliminations')->name('eliminations.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{elimination}', 'show')->name('show');
            Route::post('/{elimination}/publish', 'publish')->name('publish');
            Route::post('/{elimination}/observations', 'observe')->name('observe');
            Route::post('/{elimination}/observations/{observation}/answer', 'answer')->name('answer');
            Route::post('/{elimination}/exclude', 'exclude')->name('exclude');
            Route::post('/{elimination}/approve', 'approve')->name('approve');
            Route::post('/{elimination}/execute', 'execute')->name('execute');
            Route::post('/{elimination}/purge', 'purge')->name('purge');
            Route::post('/{elimination}/annul', 'annul')->name('annul');
            Route::get('/{elimination}/record', 'record')->name('record');
            Route::get('/{elimination}/inventory', 'inventory')->name('inventory');
        });
    });

    // Both modules work on the processes of the entity.
    Route::controller(ProcessController::class)->prefix('processes')->middleware($behind(TenantFeature::InternalAudit, TenantFeature::QualityDocuments))->name('processes.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/employees', 'employees')->name('employees');
        Route::post('/bring', 'bring')->name('bring');
        Route::put('/{process}', 'update')->name('update');
    });

    Route::middleware($behind(TenantFeature::QualityDocuments))->group(function () {
        Route::get('/process_map', ProcessMapController::class)->name('process_map.index');

        Route::controller(QualityDocumentController::class)->prefix('quality_documents')->name('quality_documents.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/excel', 'excel')->name('excel');
            Route::get('/changes', 'changes')->name('changes');
            Route::get('/changes/excel', 'changesExcel')->name('changes_excel');
            Route::get('/employees', 'employees')->name('employees');
            Route::post('/bring', 'bring')->name('bring');
            Route::post('/bring_files', 'bringFiles')->name('bring_files');
            Route::get('/{document}', 'show')->name('show');
            Route::put('/{document}', 'update')->name('update');
            Route::post('/{document}/versions', 'addVersion')->name('add_version');
            Route::get('/{document}/versions/{number}/file', 'file')->whereNumber('number')->name('file');
            Route::post('/{document}/improve', 'improve')->name('improve');
            Route::post('/{document}/repeal', 'repeal')->name('repeal');
            Route::post('/{document}/restore', 'restore')->name('restore');
        });

        Route::controller(QualityDocumentTypeController::class)->prefix('quality_document_types')->name('quality_document_types.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{type}', 'update')->name('update');
            Route::post('/policies', 'storePolicy')->name('store_policy');
            Route::put('/policies/{policy}', 'updatePolicy')->name('update_policy');
        });
    });

    Route::middleware($behind(TenantFeature::InternalAudit))->group(__DIR__.'/internal_audit.php');
});
