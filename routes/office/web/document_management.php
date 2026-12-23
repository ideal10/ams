<?php

use App\Office\Http\Controllers\ModuleIndexController;
use Illuminate\Support\Facades\Route;

Route::prefix('document_management')->name('document_management.')->group(function () {
    Route::get('/', ModuleIndexController::class)->name('index');
});
