<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Http\Requests\StoreTenantRequest;
use App\Http\Requests\UpdateTenantRequest;
use Stancl\Tenancy\Database\Models\Domain;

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

        return to_route('tenants.index', ['app_key' => $request->input('app_key')])
            ->with('success', [
                'message' => 'Tenant creado exitosamente',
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

        $tenant->update($data);

        if ($tenant->domains()->first()?->domain !== ($new_domain = $request->validated('domain'))) {
            $new_domain = Domain::firstOrCreate(['domain' => $new_domain]);
            $tenant->domains()->delete();
            $tenant->domains()->associate($new_domain);
        }

        return to_route('tenants.index', ['app_key' => $request->input('app_key')])
            ->with('success', [
                'message' => 'Tenant actualizado exitosamente',
                'tenant_url' => tenant_route($tenant->domains()->first()?->domain, 'login'),
            ]);
    }

    public function destroy(Tenant $tenant)
    {
        $tenant->domains()->delete();
        $tenant->delete();
    }
}
