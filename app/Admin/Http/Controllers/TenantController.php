<?php

namespace App\Admin\Http\Controllers;

use App\Admin\Http\Requests\StoreTenantRequest;
use App\Admin\Http\Requests\UpdateTenantRequest;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Private\Helpers\Treasury\TreasuryLogoHelper;
use App\Private\Helpers\Treasury\TreasurySignatureHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
                ->orWhere('entity', 'like', '%'.$filterSearch.'%')
                ->orWhere('department', 'like', '%'.$filterSearch.'%')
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
        $data = $request->safe()->except(['domains', 'image_file', 'signature_file']);

        foreach ($data as $k => $v) {
            if (empty($k)) {
                unset($data[$v]);
            }
        }

        $tenant = Tenant::create($data);

        foreach ($request->validated('domains') as $domain) {
            $tenant->createDomain($domain);
        }

        $this->storeUploadedImages($request, $tenant);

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
            'logo' => $tenant->run(fn (): ?string => TreasuryLogoHelper::base64ForTenant()),
            'signature' => $tenant->run(fn (): ?string => TreasurySignatureHelper::base64ForTenant()),
        ]);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->safe()->except(['domains', 'image_file', 'signature_file']);

        foreach ($data as $k => $v) {
            if (empty($k)) {
                unset($data[$v]);
            }
        }

        $tenant->update($data);

        $tenant->domains()->upsert($request->validated('domains'), ['domain']);

        $this->storeUploadedImages($request, $tenant);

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

    /**
     * Save the optional logo (`image_file`) and signature (`signature_file`) uploads.
     */
    private function storeUploadedImages(StoreTenantRequest|UpdateTenantRequest $request, Tenant $tenant): void
    {
        foreach (['image_file' => 'logo', 'signature_file' => 'signature'] as $field => $name) {
            if ($request->hasFile($field)) {
                $this->storeImage($tenant, $request->file($field), $name);
            }
        }
    }

    /**
     * Store the image where TreasuryLogoHelper / TreasurySignatureHelper read it:
     * the tenant's `private/{name}.{png|jpg}` on its local disk. Replaces any previous one.
     */
    private function storeImage(Tenant $tenant, UploadedFile $file, string $name): void
    {
        $tenant->run(function () use ($file, $name): void {
            $disk = Storage::disk('local');

            foreach (['png', 'jpg', 'jpeg'] as $extension) {
                $disk->delete("private/{$name}.{$extension}");
            }

            $disk->putFileAs('private', $file, "{$name}.".$file->guessExtension());
        });
    }
}
