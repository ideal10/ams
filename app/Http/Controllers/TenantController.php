<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTenantRequest;
use App\Http\Requests\UpdateTenantRequest;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    protected const INERTIA_PREFIX = 'tenants';

    protected const ROUTE_PREFIX = 'admin.tenants';

    public function index(): Response
    {
        $filterSearch = request()->query('search');

        $tenants = Tenant::query()
            ->with('domains')
            ->when($filterSearch, fn ($q) => $q->where('name', 'like', '%'.$filterSearch.'%')
                ->orWhereHas('domains', fn ($q) => $q->where('domain', 'like', '%'.$filterSearch.'%'))
            )
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['tenants' => $tenants]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create');
    }

    public function store(StoreTenantRequest $request): RedirectResponse
    {
        $data = $request->safe()->except(['domains']);

        foreach ($data as $k => $v) {
            if (empty($k)) {
                unset($data[$v]);
            }
        }

        $tenant = Tenant::create($data);

        foreach ($request->validated('domains') as $domain) {
            $tenant->createDomain($domain);
        }

        $tenant->provisionEntity();

        return to_route(static::ROUTE_PREFIX.'.index')->with(['admin.success' => 'Tenant creado exitosamente']);
    }

    public function edit(Tenant $tenant): Response
    {
        $database_credentials = [
            'database' => $tenant->tenancy_db_name,
            'username' => $tenant->tenancy_db_username,
        ];

        return Inertia::render(static::INERTIA_PREFIX.'/Edit', [
            'tenant' => $tenant->load('domains'),
            'databaseCredentials' => $database_credentials,
        ]);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->safe()->except(['domains']);

        foreach ($data as $k => $v) {
            if (empty($k)) {
                unset($data[$v]);
            }
        }

        $tenant->update($data);

        $tenant->domains()->upsert($request->validated('domains'), ['domain']);

        return to_route(static::ROUTE_PREFIX.'.index')->with(['admin.success' => 'Tenant actualizado exitosamente']);
    }

    public function destroy(Tenant $tenant): RedirectResponse
    {
        $tenant->domains()->delete();
        $tenant->delete();

        return back()->with([
            'admin.success' => 'Tenant eliminado exitosamente',
        ]);
    }
}
