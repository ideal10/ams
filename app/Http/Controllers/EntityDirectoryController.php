<?php

namespace App\Http\Controllers;

use App\Models\Entity;
use App\Site\Models\EntityLink;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Entidades → Directorio (ported from ideal-10.com): every entity as a card
 * with a side panel holding its accesses (Counter, Office, Financiero), its
 * other links and its dependencies. It is the entity index: with the
 * permissions, entities are created, edited and deleted from here
 * (EntityController).
 */
class EntityDirectoryController extends Controller
{
    public function index(): Response
    {
        $entities = Entity::query()
            ->with(['client', 'links.client', 'level:id,name', 'parent:id,name', 'tenant:id,name'])
            ->orderBy('name')
            ->get();

        $linkCount = $entities->sum(fn (Entity $entity): int => $entity->links->count());

        return Inertia::render('entity-directory/Index', [
            'summary' => trans_choice(':count entidad|:count entidades', $entities->count()).' · '
                .trans_choice(':count enlace en total|:count enlaces en total', $linkCount),
            'entities' => $entities->map(fn (Entity $entity): array => [
                'id' => $entity->id,
                'slug' => $entity->slug,
                'name' => $entity->name,
                'logo' => EntityController::logo($entity),
                'level' => $entity->level?->name,
                'parent' => $entity->parent?->name,
                'parentId' => $entity->parent_id,
                'tenant' => $entity->tenant?->name,
                'isActive' => $entity->is_active,
                'isListed' => $entity->is_listed,
                'linksLabel' => trans_choice(':count enlace|:count enlaces', $entity->links->count()),
                // Lowercase, accent-free text the search box matches against.
                'search' => static::searchable($entity->name.' '.$entity->slug.' '.$entity->code.' '.$entity->subdomain),
                'access' => [
                    'counter' => $entity->counterUrl(),
                    'office' => $entity->officeUrl(),
                    'financiero' => $entity->financieroUrl(),
                ],
                'links' => $entity->links->map(fn (EntityLink $link): array => [
                    'id' => $link->id,
                    'name' => $link->name,
                    'href' => $link->href,
                    'host' => $link->host(),
                    'logo' => EntityController::linkLogo($link),
                    'search' => static::searchable($link->name.' '.$link->host()),
                ])->values(),
            ])->values(),
        ]);
    }

    private static function searchable(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }
}
