<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Http\Requests\StoreTenantRequest;
use App\Http\Requests\UpdateTenantRequest;

class TenantController extends Controller
{
    public function index()
    {
        return inertia('Central/Tenants/Index', [
            'app_key' => request('app_key'),
            'tenants' => Tenant::all()->load('domains')->toArray(),
        ]);
    }

    public function create()
    {
        return inertia('Central/Tenants/Create', [
            'app_key' => request('app_key'),
        ]);
    }

    public function store(StoreTenantRequest $request)
    {
        $data = array_merge($request->safe()->except(['app_key', 'domain', 'imagen']),
            $request->hasFile('imagen')
                ? ['imagen' => base64_encode($request->file('imagen')->get())]
                : []
        );

        foreach ($data as $k => $v) {
            if (empty($k)) {
                unset($data[$v]);
            }
        }

        $tenant = Tenant::create($data);
        $tenant->createDomain($request->validated('domain'));

        return to_route('tenants.index')
            ->with('success', [
                'message' => 'Configuración del tenant guardada correctamente',
                'tenant_url' => tenant_route($tenant->domains()->first()?->domain, 'login'),
            ]);
    }

    public function show(Tenant $tenant)
    {
        //
    }

    public function edit(Tenant $tenant)
    {
        return inertia('Central/Tenants/Edit', [
            'app_key' => request('app_key'),
            'tenant' => $tenant->load('domains')->toArray(),
        ]);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Tenant $tenant)
    {
        //
    }
}
