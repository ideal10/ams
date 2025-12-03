<?php

namespace App\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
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

        return Inertia::render('Tenant/Index', ['tenants' => $tenants]);
    }

    public function create(): Response
    {
        return Inertia::render('Tenant/Create');
    }

    public function store(StoreTenantRequest $request): RedirectResponse
    {
        /*
        $data = array_merge($request->safe()->except(['image_file', 'domains']),
            $request->hasFile('image_file')
                ? ['image_url' => base64_encode($request->file('image_file')->get())]
                : []
        );
        */

        $data = $request->safe()->except(['domains', 'image_file']);

        foreach ($data as $k => $v) {
            if (empty($k)) {
                unset($data[$v]);
            }
        }

        $tenant = Tenant::create($data);

        foreach ($request->validated('domains') as $domain) {
            $tenant->createDomain($domain);
        }

        return to_route('admin.tenants.index')->with(['success' => 'Tenant creado exitosamente']);
    }

    public function edit(Tenant $tenant): Response
    {
        return Inertia::render('Tenant/Edit', ['tenant' => $tenant->load('domains')]);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant): RedirectResponse
    {
        /*
        $data = array_merge($request->safe()->except(['image_file', 'domains']),
            $request->hasFile('image_file')
                ? ['image_url' => base64_encode($request->file('image_file')->get())]
                : []
        );
        */

        $data = $request->safe()->except(['domains', 'image_file']);

        foreach ($data as $k => $v) {
            if (empty($k)) {
                unset($data[$v]);
            }
        }

        $tenant->update($data);

        $domains = array_map(fn ($d) => ['domain' => $d], $request->validated('domains'));

        $tenant->domains()->upsert($domains, ['domain']);

        return to_route('admin.tenants.index')->with(['success' => 'Tenant actualizado exitosamente']);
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
