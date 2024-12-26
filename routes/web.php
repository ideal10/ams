<?php

use App\Http\Middleware\FinancieroCentralAuth;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::middleware(FinancieroCentralAuth::class)->group(function () {
    Route::get('/setup_municipio', function (Request $request) {
        return inertia('SetupMunicipio', [
            'app_key' => $request->input('app_key'),
            'tenant' => Tenant::find($request->input('tenant_id'))
        ]);
    });

    Route::post('/setup_municipio', function (Request $request) {
        $data = $request->all();

        \App\Models\Tenant::updateOrCreate([
            'id' => $data['id']
        ], array_merge(collect($data)->except('id', 'imagen')->toArray(),
            $request->hasFile('imagen')
                ? ['imagen' => base64_encode($request->file('imagen')->get())]
                : []
        ));

        return back()
            ->with('success', 'Configuración del tenant guardada correctamente')
            ->with('tenant_url', route('index', ['tenant' => $data['id']]));
    })->name('setup_municipio');
});
