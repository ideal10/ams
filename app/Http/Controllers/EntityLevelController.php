<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEntityLevelRequest;
use App\Http\Requests\UpdateEntityLevelRequest;
use App\Models\EntityLevel;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Levels of the entity hierarchy (department, municipality, dependency...),
 * managed inline on a single page.
 */
class EntityLevelController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('entity-levels/Index', [
            'levels' => EntityLevel::ordered()->withCount('entities')->get(),
        ]);
    }

    public function store(StoreEntityLevelRequest $request): RedirectResponse
    {
        EntityLevel::create($request->validated());

        return back()->with(['admin.success' => 'Nivel creado exitosamente']);
    }

    public function update(UpdateEntityLevelRequest $request, EntityLevel $entityLevel): RedirectResponse
    {
        $entityLevel->update($request->validated());

        return back()->with(['admin.success' => 'Nivel actualizado exitosamente']);
    }

    /**
     * Entities on the level keep existing; their level is cleared by the foreign key.
     */
    public function destroy(EntityLevel $entityLevel): RedirectResponse
    {
        $entityLevel->delete();

        return back()->with(['admin.success' => 'Nivel eliminado exitosamente']);
    }
}
