<?php

use App\Private\Enums\HumanResources\PayrollSheetFormat;
use App\Private\Http\Controllers\HumanResources\PayrollSheetController;
use Illuminate\Support\Facades\Route;

Route::prefix('human_resources')->group(function () {
    Route::get('payroll_sheet_formats', fn () => response()->json(PayrollSheetFormat::getValues()))->name('payroll_sheet_formats.index'); // TODO: move to api route
    Route::resource('payroll_sheets', PayrollSheetController::class)->except(['edit', 'update']);
});
