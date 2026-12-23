<?php

use App\Office\Http\Controllers\DocumentManagement\ArchiveLocationController;
use App\Office\Http\Controllers\DocumentManagement\RetentionScheduleController;
use App\Office\Http\Controllers\ModuleIndexController;
use Illuminate\Support\Facades\Route;

Route::prefix('document_management')->name('document_management.')->group(function () {
    Route::get('/', ModuleIndexController::class)->name('index');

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
});
