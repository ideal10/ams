<?php

namespace App\Http\Controllers;

use App\Enums\Portal;
use App\Models\Entity;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Central landing page: the directory of active entities, read from the
 * central `entities` table only, with links to each enabled portal.
 *
 * Main's page, kept while the Site is dark: an admin domain that is not in
 * `APP_SITE_DOMAINS` serves it at `/` (bootstrap/app.php). It has its own
 * Bootstrap bundle (resources/js/welcome.ts), since the Admin bundle is
 * Tailwind now.
 */
class WelcomeController extends Controller
{
    public function index(Request $request): Response|SymfonyResponse
    {
        // An Inertia visit from the Admin bundle cannot resolve this page: load it in full.
        if ($request->header('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        Inertia::setRootView('welcome');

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
