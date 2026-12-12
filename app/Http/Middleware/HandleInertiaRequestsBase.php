<?php

namespace App\Http\Middleware;

use App\Enums\OfficeModule;
use App\Enums\Portal;
use App\Models\Entity;
use App\Models\Tenant;
use App\Office\Models\EntitySetting;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Laravel\Pennant\Feature;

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
                // Optional link next to the error, to the page that fixes it: {label, href}.
                'errorAction' => fn () => $request->session()->get("{$p}error_action"),
                'warning' => fn () => $request->session()->get("{$p}warning"),
                'success' => fn () => $request->session()->get("{$p}success"),
                'info' => fn () => $request->session()->get("{$p}info"),
            ],

            'entity' => fn (): ?array => $this->entityProps(),
        ]);
    }

    /**
     * The current tenant's entity: identity, branding, the portals it serves,
     * the Office modules it has active and the entity's business settings
     * (only the attributes {@see settingAttributes()} allows). Null outside a
     * tenant.
     *
     * @return array{id: string, name: string, slug: string, branding: array<string, mixed>|null, portals: list<string>, modules: list<string>, settings: array<string, mixed>}|null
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
            'settings' => EntitySetting::current()->only($this->settingAttributes()),
            'portals' => array_map(fn (Portal $portal): string => $portal->value, $entity->enabledPortals()),
            'modules' => collect(OfficeModule::cases())
                ->filter(fn (OfficeModule $module): bool => Feature::for($entity)->active($module->featureName()))
                ->map(fn (OfficeModule $module): string => $module->value)
                ->values()
                ->all(),
        ];
    }

    /**
     * The entity settings this portal shares with its pages. Citizen-facing
     * portals get the public identity and contact fields only; Office, which
     * serves the entity's staff, overrides this with every attribute.
     *
     * @return list<string>
     */
    protected function settingAttributes(): array
    {
        return EntitySetting::PUBLIC_ATTRIBUTES;
    }
}
