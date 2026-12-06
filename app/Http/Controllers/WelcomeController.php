<?php

namespace App\Http\Controllers;

use App\Enums\Portal;
use App\Models\Entity;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Central landing page: the directory of active entities, read from the
 * central `entities` table only, with links to each enabled portal.
 */
class WelcomeController extends Controller
{
    public function index(Request $request): Response
    {
        $entries = Entity::active()
            ->with(['tenant.domains', 'level:id,name', 'parent:id,name'])
            ->orderBy('name')
            ->get()
            ->map(fn (Entity $entity): array => $this->entry($entity, $request->getHost()))
            ->values();

        return Inertia::render('Welcome', ['entities' => $entries]);
    }

    /**
     * @return array{name: string, slug: string, logo: string|null, description: string|null, counter_href: string|null, office_href: string|null}
     */
    private function entry(Entity $entity, string $centralHost): array
    {
        $domain = $entity->tenant?->domains->first()?->domain;
        $host = $domain === null ? null : $domain.'.'.$centralHost;

        return [
            'name' => $entity->name,
            'slug' => $entity->slug,
            'logo' => $entity->branding['logo'] ?? null,
            'description' => collect([$entity->level?->name, $entity->parent?->name])->filter()->implode(' · ') ?: null,
            'counter_href' => $host !== null && $entity->isPortalEnabled(Portal::Counter) ? tenant_route($host, 'counter.home') : null,
            'office_href' => $host !== null && $entity->isPortalEnabled(Portal::Office) ? tenant_route($host, 'office.root') : null,
        ];
    }
}
