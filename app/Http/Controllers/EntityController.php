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

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', $this->formOptions(null));
    }

    public function store(StoreEntityRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $entity = Entity::create($request->safe()->except('modules'));
            $this->syncModules($entity, $request->validated('modules', $this->allModules()));
        });

        return to_route(static::ROUTE_PREFIX.'.index')->with(['admin.success' => 'Entidad creada exitosamente']);
    }

    public function edit(Entity $entity): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', [
            'entity' => $entity,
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
