<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTenantRequest;
use App\Http\Requests\UpdateTenantRequest;
use App\Models\Tenant;
use Illuminate\Http\Request;

class TenantController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return inertia('Central/Tenants/Index', [
            'app_key' => request('app_key'),
            'tenants' => Tenant::all()->load('domains')->toArray(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return inertia('Central/Tenants/Create', [
            'app_key' => request('app_key'),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $data = array_merge($request->except(['app_key', 'domain', 'imagen']),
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
        $tenant->createDomain($request->get('domain'));

        return to_route('tenants.index')
            ->with('success', [
                'message' => 'Configuración del tenant guardada correctamente',
                'tenant_url' => tenant_route($tenant->domains()->first()?->domain, 'login'),
            ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(Tenant $tenant)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Tenant $tenant)
    {
        return inertia('Central/Tenants/Edit', [
            'app_key' => request('app_key'),
            'tenant' => $tenant->load('domains')->toArray(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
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
