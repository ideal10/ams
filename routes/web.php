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
        $tenant = Tenant::find($request->input('tenant_id'))?->only(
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
            'cuentaBanco',
            'pasarela_pago',
            'wompi_public_key',
            'wompi_private_key',
            'wompi_events_secret',
            'wompi_integrity_secret',
            'wompi_public_key_local',
            'wompi_private_key_local',
            'wompi_events_secret_local',
            'wompi_integrity_secret_local',
            'ecollect_api_key',
            'ecollect_entity_code',
            'nuvei_api_key',
            'nuvei_api_login',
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
        ], array_merge(collect($data)->except('id', 'imagen')->toArray(),
            $request->hasFile('imagen')
                ? ['imagen' => base64_encode($request->file('imagen')->get())]
                : []
        ));

        return to_route('index', ['tenant' => $data['id']]);
    })->name('setup_municipio');
});
