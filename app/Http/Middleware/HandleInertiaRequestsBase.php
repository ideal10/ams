<?php

namespace App\Http\Middleware;

use App\Enums\OfficeModule;
use App\Enums\Portal;
use App\Models\Entity;
use App\Models\Tenant;
use Laravel\Pennant\Feature;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequestsBase extends Middleware
{
    /**
     * Session key prefix for flash messages, scoped to each subapp to prevent
     * flash leakage across the shared session store (e.g. 'office.', 'counter.').
     */
    protected string $flashPrefix = '';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Defines the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     */
    public function share(Request $request): array
    {
        $p = $this->flashPrefix;

        return array_merge(parent::share($request), [
            'flash' => [
                'error' => fn () => $request->session()->get("{$p}error"),
                'warning' => fn () => $request->session()->get("{$p}warning"),
                'success' => fn () => $request->session()->get("{$p}success"),
                'info' => fn () => $request->session()->get("{$p}info"),
            ],

            'tenant' => function () {
                $tenant = tenant();

                if ($tenant instanceof Tenant) {
                    return $tenant->except(['id']);
                }

                return null;
            },

            'entity' => fn (): ?array => $this->entityProps(),
        ]);
    }

    /**
     * The current tenant's entity: identity, branding, the portals it serves
     * and the Office modules it has active. Null outside a tenant.
     *
     * @return array{id: string, name: string, slug: string, branding: array<string, mixed>|null, portals: list<string>, modules: list<string>}|null
     */
    private function entityProps(): ?array
    {
        $entity = tenant() instanceof Tenant ? tenant()->entityRecord : null;

        if (! $entity instanceof Entity) {
            return null;
        }

        return [
            'id' => $entity->id,
            'name' => $entity->name,
            'slug' => $entity->slug,
            'branding' => $entity->branding,
            'portals' => array_map(fn (Portal $portal): string => $portal->value, $entity->enabledPortals()),
            'modules' => collect(OfficeModule::cases())
                ->filter(fn (OfficeModule $module): bool => Feature::for($entity)->active($module->featureName()))
                ->map(fn (OfficeModule $module): string => $module->value)
                ->values()
                ->all(),
        ];
    }
}
