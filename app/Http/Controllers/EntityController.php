<?php

namespace App\Http\Controllers;

use App\Enums\OfficeModule;
use App\Http\Requests\StoreEntityRequest;
use App\Http\Requests\UpdateEntityRequest;
use App\Models\Entity;
use App\Models\EntityLevel;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;

class EntityController extends Controller
{
    protected const INERTIA_PREFIX = 'entities';

    protected const ROUTE_PREFIX = 'admin.entities';

    public function index(Request $request): Response
    {
        $search = $request->query('search');

        $entities = Entity::query()
            ->with(['tenant:id,name', 'parent:id,name', 'level:id,name'])
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('slug', 'like', '%'.$search.'%')
                ->orWhere('code', 'like', '%'.$search.'%')
            ))
            ->orderBy('name')
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['entities' => $entities]);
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

        DB::transaction(function () use ($request, $tenant): void {
            $entity = Entity::create([
                ...$request->safe()->except(['modules', 'tenant_mode']),
                'tenant_id' => $tenant?->id ?? $request->validated('tenant_id'),
            ]);
            $this->syncModules($entity, $request->validated('modules', $this->allModules()));
        });

        $message = $tenant === null ? 'Entidad creada exitosamente' : 'Entidad y tenant creados exitosamente';

        return to_route(static::ROUTE_PREFIX.'.index')->with(['admin.success' => $message]);
    }

    public function edit(Entity $entity): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', [
            'entity' => $entity,
            'urls' => [
                'financiero' => $entity->financieroUrl(),
                'counter' => $entity->counterUrl(),
                'office' => $entity->officeUrl(),
            ],
            'modules' => $this->activeModules($entity),
            ...$this->formOptions($entity),
        ]);
    }

    public function update(UpdateEntityRequest $request, Entity $entity): RedirectResponse
    {
        DB::transaction(function () use ($request, $entity): void {
            $entity->update($request->safe()->except('modules'));

            if ($request->has('modules')) {
                $this->syncModules($entity, $request->validated('modules', []));
            }
        });

        return to_route(static::ROUTE_PREFIX.'.index')->with(['admin.success' => 'Entidad actualizada exitosamente']);
    }

    public function destroy(Entity $entity): RedirectResponse
    {
        Feature::for($entity)->forget(array_map(fn (OfficeModule $module): string => $module->featureName(), OfficeModule::cases()));
        $entity->delete();

        return back()->with(['admin.success' => 'Entidad eliminada exitosamente']);
    }

    /**
     * Create the wizard's new tenant, named after the entity, on the entity's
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
