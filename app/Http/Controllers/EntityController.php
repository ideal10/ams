<?php

namespace App\Http\Controllers;

use App\Enums\EntityLinkKind;
use App\Enums\OfficeModule;
use App\Http\Requests\StoreEntityRequest;
use App\Http\Requests\UpdateEntityRequest;
use App\Models\ElectronicPaymentSetting;
use App\Models\Entity;
use App\Models\EntityLevel;
use App\Models\FinancieroServicePrincipal;
use App\Models\Tenant;
use App\Office\Helpers\Treasury\TreasuryLogoHelper;
use App\Office\Helpers\Treasury\TreasurySignatureHelper;
use App\Site\Models\Client;
use App\Site\Models\EntityLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;
use Throwable;

/**
 * Creating (the wizard), editing and deleting entities; they are listed in
 * the directory (EntityDirectoryController). The edit form merges ideal-10's
 * entity editor (logo, client, product links) with AMS: subdomain, level,
 * parent, the tenant with its domains, the portals and the Office modules.
 */
class EntityController extends Controller
{
    protected const INERTIA_PREFIX = 'entities';

    /** Common product links offered as one-click shortcuts in the editor. */
    private const SUGGESTIONS = ['Sitio web', 'Sede electrónica', 'Portal de transparencia', 'PQRS', 'Correo institucional'];

    /**
     * Logo of an entity (EntityLogo.vue): its image, or its initials.
     *
     * @return array{name: string, url: string|null, initials: string}
     */
    public static function logo(Entity $entity): array
    {
        return ['name' => $entity->name, 'url' => $entity->logo_url, 'initials' => $entity->initials];
    }

    /**
     * A product link shows its client's logo, or its initials.
     *
     * @return array{name: string, url: string|null, initials: string}
     */
    public static function linkLogo(EntityLink $link): array
    {
        return [
            'name' => $link->name,
            'url' => $link->client?->img_url,
            'initials' => (new Entity)->forceFill(['name' => $link->name])->initials,
        ];
    }

    /**
     * The creation wizard. `domainSuffix` is the host AMS subdomains hang from
     * and `financieroDomain` the one Financiero subdomains hang from.
     */
    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'domainSuffix' => Entity::amsBaseDomain(),
            'financieroDomain' => config('services.financiero.host'),
            'clients' => $this->clients(),
            ...$this->formOptions(null),
        ]);
    }

    /**
     * Creates the entity and, when the wizard asks for it, its tenant first. The
     * tenant is created outside the transaction because creating it also creates
     * and migrates its database (queued in production).
     */
    public function store(StoreEntityRequest $request): RedirectResponse
    {
        $tenant = $request->createsTenant() ? $this->createTenant($request) : null;

        $entity = DB::transaction(function () use ($request, $tenant): Entity {
            $entity = Entity::create([
                ...$request->safe()->except($this->nonColumnFields()),
                'tenant_id' => $tenant?->id ?? $request->validated('tenant_id'),
            ]);
            $this->saveLogo($entity, $request);

            if ($request->has('links')) {
                $this->syncLinks($entity, $request);
            }

            $this->syncModules($entity, $request->has('modules') ? ($request->validated('modules') ?? []) : $this->allModules());

            return $entity;
        });

        $message = $tenant === null ? __('Entidad creada.') : __('Entidad y tenant creados.');

        return to_route('admin.entities.edit', $entity)->with('admin.status', $message);
    }

    public function edit(Entity $entity): Response
    {
        $entity->load(['client', 'links.client', 'tenant.domains']);

        return Inertia::render(static::INERTIA_PREFIX.'/Edit', [
            'entity' => $entity->only([
                'id', 'slug', 'name', 'subdomain', 'code', 'parent_id', 'entity_level_id', 'tenant_id',
                'is_active', 'is_listed', 'is_office_enabled', 'is_counter_enabled',
            ]),
            'identity' => [
                'uploaded' => $this->uploadedLogoUrl($entity),
                'clientId' => $entity->client_id,
            ],
            'rows' => $entity->links->map(fn (EntityLink $link): array => [
                'id' => $link->id,
                'name' => $link->name,
                'href' => $link->href,
                'clientId' => $link->client_id,
            ])->values(),
            'clients' => $this->clients(),
            'suggestions' => self::SUGGESTIONS,
            'urls' => [
                'financiero' => $entity->financieroUrl(),
                'counter' => $entity->counterUrl(),
                'office' => $entity->officeUrl(),
            ],
            'tenant' => $entity->tenant === null ? null : $this->tenantProps($entity->tenant),
            'integrations' => $entity->tenant === null ? null : $this->integrations($entity->tenant),
            'domainSuffix' => Entity::amsBaseDomain(),
            'financieroDomain' => config('services.financiero.host'),
            'modules' => $this->activeModules($entity),
            ...$this->formOptions($entity),
        ]);
    }

    /**
     * Saves the form. Product links and modules are what the form sends: a
     * link or module left out is removed or turned off. An entity without a
     * tenant may get a new one here, like in the wizard.
     */
    public function update(UpdateEntityRequest $request, Entity $entity): RedirectResponse
    {
        $tenant = $request->createsTenant() ? $this->createTenant($request) : null;

        DB::transaction(function () use ($request, $entity, $tenant): void {
            $entity->update([
                ...$request->safe()->except($this->nonColumnFields()),
                'tenant_id' => $tenant?->id ?? $request->validated('tenant_id'),
            ]);
            $this->saveLogo($entity, $request);
            $this->syncLinks($entity, $request);
            $this->syncModules($entity, $request->validated('modules') ?? []);
        });

        $message = $tenant === null ? __('Cambios guardados.') : __('Cambios guardados y tenant creado.');

        return to_route('admin.entities.edit', $entity)->with('admin.status', $message);
    }

    public function destroy(Entity $entity): RedirectResponse
    {
        Feature::for($entity)->forget(array_map(fn (OfficeModule $module): string => $module->featureName(), OfficeModule::cases()));
        $this->deleteUploadedLogo($entity->branding['logo'] ?? null);
        $entity->delete();

        return to_route('admin.entity-directory.index')->with('admin.status', __('Entidad eliminada.'));
    }

    /**
     * Request fields that are not entity columns: they are saved apart.
     *
     * @return list<string>
     */
    private function nonColumnFields(): array
    {
        return ['modules', 'tenant_mode', 'logo', 'client_id', 'remove_logo', 'links'];
    }

    /**
     * Create the new tenant, named after the entity, on the entity's
     * subdomain. The tenant pipeline seeds its `entity_settings` (legal name =
     * this name).
     */
    private function createTenant(StoreEntityRequest $request): Tenant
    {
        $tenant = Tenant::create(['name' => $request->validated('name')]);
        $tenant->createDomain(['domain' => $request->validated('subdomain')]);

        return $tenant;
    }

    /**
     * The logo is `branding.logo` (a path on the public disk) or a client's
     * logo (`client_id`). A new upload wins, then a chosen client; otherwise
     * the current upload is kept unless it was removed. A replaced or dropped
     * upload is deleted from disk. The other `branding` keys (the colours
     * from entity-portals, no longer edited here) are kept as they are.
     */
    private function saveLogo(Entity $entity, StoreEntityRequest $request): void
    {
        $current = $entity->branding['logo'] ?? null;
        $upload = $request->file('logo');
        $clientId = $request->validated('client_id');

        $logo = match (true) {
            $upload instanceof UploadedFile => $upload->store('entities', 'public'),
            $clientId !== null, $request->boolean('remove_logo') => null,
            default => $current,
        };

        if ($current !== null && $logo !== $current) {
            $this->deleteUploadedLogo($current);
        }

        $entity->forceFill([
            'branding' => [...($entity->branding ?? []), 'logo' => $logo],
            'client_id' => $upload === null && $clientId !== null ? (int) $clientId : null,
        ])->save();
    }

    /**
     * Only files this form uploaded are deleted; an absolute URL is left alone.
     */
    private function deleteUploadedLogo(?string $logo): void
    {
        if (filled($logo) && ! preg_match('#^(https?:)?//|^/#', $logo)) {
            Storage::disk('public')->delete($logo);
        }
    }

    private function uploadedLogoUrl(Entity $entity): ?string
    {
        $logo = $entity->branding['logo'] ?? null;

        if (blank($logo)) {
            return null;
        }

        return preg_match('#^(https?:)?//|^/#', $logo) ? $logo : Storage::disk('public')->url($logo);
    }

    /**
     * Make the entity's product links match the submitted rows: rows with a
     * known id are updated, rows without one are created, and links missing
     * from the submission are deleted. Order follows the submission order;
     * the kind follows the address (web or other).
     */
    private function syncLinks(Entity $entity, StoreEntityRequest $request): void
    {
        $existing = $entity->links()->get()->keyBy('id');
        $keptIds = [];

        // validated() may list the rows out of order (rows with an id first): sort by index.
        $submitted = $request->validated('links') ?? [];
        ksort($submitted);

        foreach (array_values($submitted) as $position => $row) {
            $link = isset($row['id']) ? $existing->get((int) $row['id']) : null;
            $href = trim($row['href']);

            $attributes = [
                'name' => trim($row['name']),
                'href' => $href,
                'kind' => in_array(parse_url($href, PHP_URL_SCHEME), ['http', 'https'], true) ? EntityLinkKind::Website : EntityLinkKind::Other,
                'client_id' => isset($row['client_id']) ? (int) $row['client_id'] : null,
                'order' => $position + 1,
            ];

            if ($link !== null) {
                $link->update($attributes);
                $keptIds[] = $link->id;
            } else {
                $keptIds[] = $entity->links()->create($attributes)->id;
            }
        }

        $existing->except($keptIds)->each->delete();
    }

    /**
     * The tenant's name and domains for the AMS section. While the tenant has
     * `tenant-settings` off, Admin also edits its business data and its PDF
     * logo and signature there (TenantController::update), as main's tenant
     * form did; `settings` and `images` are null once the flag is on.
     *
     * @return array{id: string, name: string, domains: mixed, managesEntitySettings: bool, settings: array<string, mixed>|null, images: array{logo: string|null, signature: string|null}|null}
     */
    private function tenantProps(Tenant $tenant): array
    {
        $managesEntitySettings = TenantController::managesEntitySettings($tenant);

        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'domains' => $tenant->domains->pluck('domain')->values(),
            'managesEntitySettings' => $managesEntitySettings,
            'settings' => $managesEntitySettings
                ? collect(TenantController::BUSINESS_FIELDS)->mapWithKeys(fn (string $field): array => [$field => $tenant->getAttribute($field)])->all()
                : null,
            'images' => $managesEntitySettings ? $this->tenantImages($tenant) : null,
        ];
    }

    /**
     * The tenant's PDF logo and signature as data URIs, or nulls when its
     * storage cannot be read.
     *
     * @return array{logo: string|null, signature: string|null}
     */
    private function tenantImages(Tenant $tenant): array
    {
        try {
            return $tenant->run(fn (): array => [
                'logo' => TreasuryLogoHelper::base64ForTenant(),
                'signature' => TreasurySignatureHelper::base64ForTenant(),
            ]);
        } catch (Throwable) {
            // run() does not end tenancy when the callback throws.
            tenancy()->end();

            return ['logo' => null, 'signature' => null];
        }
    }

    /**
     * What the side panel says about the tenant's integrations: how many
     * electronic payment settings it has (kept centrally, as on main) and
     * whether the Financiero bridge is configured.
     *
     * @return array{paymentSettings: array{total: int, active: int}|null, financiero: array{hasApiToken: bool, hasServiceToken: bool}}
     */
    private function integrations(Tenant $tenant): array
    {
        $paymentSettings = [
            'total' => ElectronicPaymentSetting::where('tenant_id', $tenant->id)->count(),
            'active' => ElectronicPaymentSetting::where('tenant_id', $tenant->id)->where('is_active', true)->count(),
        ];

        return [
            'paymentSettings' => $paymentSettings,
            'financiero' => [
                'hasApiToken' => filled($tenant->financiero_api_token),
                'hasServiceToken' => FinancieroServicePrincipal::where('tenant_id', $tenant->id)->whereHas('tokens')->exists(),
            ],
        ];
    }

    /**
     * Clients whose logo an entity or a product link may reuse.
     *
     * @return list<array{id: int, name: string, img: string|null}>
     */
    private function clients(): array
    {
        return Client::query()->orderBy('name')->get()
            ->map(fn (Client $client): array => ['id' => $client->id, 'name' => $client->name, 'img' => $client->img_url])
            ->all();
    }

    /**
     * Choices for the parent, level, tenant and module selects. Tenants already
     * attached to another entity are left out; the edited entity's own tenant
     * stays so it can be kept. Parents leave out the entity and its descendants.
     *
     * @return array{parents: list<array{id: string, name: string}>, levels: list<array{id: int, name: string}>, tenants: list<array{id: string, name: string}>, availableModules: list<array{value: string, label: string}>}
     */
    private function formOptions(?Entity $entity): array
    {
        $excludedParentIds = $entity === null ? [] : [$entity->id, ...$entity->descendants()->modelKeys()];

        return [
            'parents' => Entity::query()->whereKeyNot($excludedParentIds)->orderBy('name')->get(['id', 'name'])->toArray(),
            'levels' => EntityLevel::ordered()->get(['id', 'name'])->toArray(),
            'tenants' => Tenant::query()
                ->whereDoesntHave('entityRecord', fn ($query) => $query->when($entity, fn ($query) => $query->whereKeyNot($entity->id)))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Tenant $tenant): array => ['id' => $tenant->id, 'name' => $tenant->name])
                ->all(),
            'availableModules' => array_map(fn (OfficeModule $module): array => [
                'value' => $module->value,
                'label' => $module->label(),
            ], OfficeModule::cases()),
        ];
    }

    /**
     * @return list<string>
     */
    private function activeModules(Entity $entity): array
    {
        return array_values(array_map(
            fn (OfficeModule $module): string => $module->value,
            array_filter(OfficeModule::cases(), fn (OfficeModule $module): bool => Feature::for($entity)->active($module->featureName())),
        ));
    }

    /**
     * @return list<string>
     */
    private function allModules(): array
    {
        return array_map(fn (OfficeModule $module): string => $module->value, OfficeModule::cases());
    }

    /**
     * @param  list<string>  $enabled
     */
    private function syncModules(Entity $entity, array $enabled): void
    {
        foreach (OfficeModule::cases() as $module) {
            if (in_array($module->value, $enabled, true)) {
                Feature::for($entity)->activate($module->featureName());
            } else {
                Feature::for($entity)->deactivate($module->featureName());
            }
        }
    }
}
