<?php

namespace App\Private\Http\Controllers\Treasury\ICATax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\ICATax\Concept;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConceptController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/ica-tax-settings/concepts';

    protected const ROUTE_PREFIX = 'private.treasury.ica_tax_settings.concepts';

    public function index(): Response
    {
        $filter_year = request('year');

        $concepts = Concept::query()
            ->when($filter_year, fn ($q) => $q->where('applies_from_year', $filter_year))
            ->orderByDesc('applies_from_year')
            ->orderBy('type')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['concepts' => $concepts]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:commercial,industrial,services',
            'value' => 'required|numeric|min:0',
            'applies_from_year' => 'required|integer|min:2000|max:2100',
            'applies_to_year' => 'nullable|integer|min:2000|max:2100|gte:applies_from_year',
            'legacy_concept_code' => 'nullable|string|max:255',
        ]);

        Concept::create($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Tarifa creada correctamente.');
    }

    public function edit(Concept $concept): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', ['concept' => $concept]);
    }

    public function update(Request $request, Concept $concept): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:commercial,industrial,services',
            'value' => 'required|numeric|min:0',
            'applies_from_year' => 'required|integer|min:2000|max:2100',
            'applies_to_year' => 'nullable|integer|min:2000|max:2100|gte:applies_from_year',
            'legacy_concept_code' => 'nullable|string|max:255',
        ]);

        $concept->update($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Tarifa actualizada correctamente.');
    }

    public function activeToggle(Concept $concept): RedirectResponse
    {
        $concept->toggleActive();

        return back();
    }

    public function destroy(Concept $concept): RedirectResponse
    {
        $concept->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Tarifa eliminada correctamente.');
    }
}
