<?php

namespace App\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Admin\Models\Tenant;
use App\Admin\Http\Requests\StoreTenantRequest;
use App\Admin\Http\Requests\UpdateTenantRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function index(): Response
    {
        $filterSearch = request()->query('search');

        $tenants = Tenant::query()
            ->with('domains')
            ->when($filterSearch, fn ($q) =>
                $q->where('name', 'like', '%' . $filterSearch . '%')
                    ->orWhere('entity', 'like', '%' . $filterSearch . '%')
                    ->orWhere('department', 'like', '%' . $filterSearch . '%')
                    ->orWhereHas('domains', fn ($q) => $q->where('domain', 'like', '%' . $filterSearch . '%'))
            )
            ->paginate(15)->withQueryString();

        return Inertia::render('Tenants/Index', ['tenants' => $tenants]);
    }

    public function create(): Response
    {
        return Inertia::render('Tenants/Create');
    }

    public function store(StoreTenantRequest $request): RedirectResponse
    {
        $data = array_merge($request->safe()->except(['domain', 'imagen']),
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

        return to_route('admins.tenants.index', ['app_key' => $request->input('app_key')])
            ->with([
                'success' => 'Tenant creado exitosamente',
                'tenant_url' => tenant_route($tenant->domains->first()?->domain, 'login'),
            ]);
    }

    public function edit(Tenant $tenant): Response
    {
        return Inertia::render('Admin/Tenants/Edit', [
            'tenant' => $tenant->load('domains')->toArray(),
        ]);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant): RedirectResponse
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
        $tenant->domains()->upsert([['domain' => $request->validated('domain')]], ['domain']);

        return to_route('admin.tenants.index')
            ->with([
                'success' => 'Tenant actualizado exitosamente',
                'tenant_url' => tenant_route($tenant->domains->first()?->domain, 'login'),
            ]);
    }

    public function destroy(Tenant $tenant): RedirectResponse
    {
        $tenant->domains()->delete();
        $tenant->delete();

        return back()->with([
            'success' => 'Tenant eliminado exitosamente',
        ]);
    }
}
