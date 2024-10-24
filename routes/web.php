<?php

use App\Http\Middleware\FinancieroCentralAuth;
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
        $tenant = tenant($request->input('tenant_id'))
        ?->only(
            'id',
            'tenancy_db_name',
            'tenancy_db_username',
            'tenancy_db_password',
            'nombre',
            'nit',
            'lema',
            'imagen',
            'direccion',
            'entidad',
            'correo',
            'pagina',
            'telefono',
            'pasarela_pago',
            'sign',
            'publicKey',
        );

        return inertia('SetupMunicipio', [
            'app_key' => $request->input('app_key'),
            'tenant' => $tenant
        ]);
    });

    Route::post('/setup_municipio', function (Request $request) {
        $data = $request->all();

        \App\Models\Tenant::updateOrCreate([
            'id' => $data['id']
        ], array_merge(collect($data)->except('id', 'imagen'), [
            'imagen' => base64_encode($request->file('imagen')->get()),
        ]));

        return to_route('index', ['tenant' => $data['domain']]);
    })->name('setup_municipio');
});
