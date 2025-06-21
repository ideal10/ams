<?php

use Illuminate\Support\Facades\Route;
use App\Enums\GestionHumana\OperadorPlanilla;
use App\Organization\Http\Controllers\GestionHumana\RawPlanillaController;

Route::prefix('gestion_humana')->group(function () {
    Route::get('operador_planillas', fn () => response()->json(OperadorPlanilla::getValues()))->name('operador_planillas.index'); // TODO: move to api route
    Route::resource('raw_planillas', RawPlanillaController::class)->except(['edit', 'update']);
});
