<?php

namespace App\Site\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Site\Models\EntityLink;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public entity directory (/entidades): every active, listed entity with
 * its citizen and staff portals, its Financiero and its other systems.
 */
class EntityDirectoryController extends Controller
{
    public function index(): Response
    {
        $entities = Entity::listed()
            ->with(['client', 'level', 'links', 'tenant'])
            ->orderBy('name')
            ->get();

        return Inertia::render('Entities', [
            'entities' => $entities->map(fn (Entity $entity): array => [
                'id' => $entity->id,
                'name' => $entity->name,
                'logo' => $entity->logo_url,
                'initials' => $entity->initials,
                'level' => $entity->level?->name,
                'counter' => $entity->counterUrl(),
                'office' => $entity->officeUrl(),
                'financiero' => $entity->financieroUrl(),
                'links' => $entity->links->map(fn (EntityLink $link): array => [
                    'id' => $link->id,
                    'name' => $link->name,
                    'href' => $link->href,
                    'host' => $link->host(),
                ])->values(),
                'search' => Str::lower(Str::ascii($entity->name.' '.$entity->level?->name.' '.$entity->links->pluck('name')->implode(' '))),
            ])->values(),
        ]);
    }
}
