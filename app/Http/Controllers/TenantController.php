<?php

namespace App\Http\Controllers;

use App\Enums\TenantFeature;
use App\Http\Middleware\EnsureCommandRunnerIsAvailable;
use App\Http\Requests\UpdateTenantRequest;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Entidades → Tenants lists the tenants; a tenant is edited from its entity
 * (Entidades → Directorio → Editar): its name and domains are saved here.
 * Tenants are created by the entity wizard or the entity form.
 *
 * Until a tenant turns on `tenant-settings`, the entity's AMS section also
 * edits the tenant's business data and its PDF logo and signature (the
 * central `tenants` columns, as on main); after that, the entity's staff
 * edit them in Office and only the name and domains are saved here. A new
 * tenant starts with the flag off.
 */
class TenantController extends Controller
{
    /**
     * The business data fields Admin keeps editing while `tenant-settings` is off.
     */
    public const BUSINESS_FIELDS = ['entity', 'department', 'identification_number', 'slogan', 'address', 'email', 'website', 'phone_number'];

    /**
     * Entidades → Tenants: every tenant with its id (to copy into commands),
     * its entity, domains and the features it has on. Clicking one opens a
     * side card with its feature switches (saved by TenantFeatureController).
     */
    public function index(Request $request): Response
    {
        $tenants = Tenant::query()
            ->with(['domains:id,domain,tenant_id', 'entityRecord:id,slug,name,tenant_id'])
            ->orderBy('name')
            ->get();

        $active = TenantFeature::activeByTenant($tenants);

        return Inertia::render('tenants/Index', [
            'tenants' => $tenants->map(fn (Tenant $tenant): array => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'entity' => $tenant->entityRecord?->only(['id', 'slug', 'name']),
                'domains' => $tenant->domains->pluck('domain')->values(),
                'features' => $active[$tenant->id] ?? [],
            ])->values(),
            'features' => TenantFeature::options(),
            // "Usar en un script" leads to the command runner, when this user has it.
            'commandRunner' => EnsureCommandRunnerIsAvailable::allows($request->user('admin')),
        ]);
    }

    /**
     * The old tenant page leads to the tenant's entity.
     */
    public function edit(Tenant $tenant): RedirectResponse
    {
        $entity = $tenant->entityRecord;

        return $entity === null
            ? to_route('admin.entity-directory.index')
            : to_route('admin.entities.edit', $entity);
    }

    /**
     * Saves the name and makes the domains match the submitted list. The
     * entity's subdomain must be one of the tenant's, so it is re-synced.
     * With `tenant-settings` off, also saves the business data and images.
     */
    public function update(UpdateTenantRequest $request, Tenant $tenant): RedirectResponse
    {
        $domains = $request->domainNames();
        $managesEntitySettings = self::managesEntitySettings($tenant);

        DB::transaction(function () use ($request, $tenant, $domains, $managesEntitySettings): void {
            $attributes = ['name' => $request->validated('name')];

            if ($managesEntitySettings) {
                $attributes += $request->safe()->only(self::BUSINESS_FIELDS);
            }

            $tenant->update($attributes);

            $tenant->domains()->whereNotIn('domain', $domains)->get()->each->delete();
            $existing = $tenant->domains()->pluck('domain')->all();

            foreach (array_diff($domains, $existing) as $domain) {
                $tenant->createDomain(['domain' => $domain]);
            }

            $tenant->entityRecord?->syncSubdomainWithTenant();
        });

        if ($managesEntitySettings) {
            $this->storeUploadedImages($request, $tenant);
        }

        return $this->edit($tenant->refresh())->with('admin.status', __('Tenant actualizado.'));
    }

    /**
     * Whether Admin still edits the tenant's business data and images.
     */
    public static function managesEntitySettings(Tenant $tenant): bool
    {
        return ! TenantFeature::TenantSettings->active($tenant);
    }

    /**
     * Save the optional logo (`image_file`) and signature (`signature_file`) uploads.
     */
    private function storeUploadedImages(UpdateTenantRequest $request, Tenant $tenant): void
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
