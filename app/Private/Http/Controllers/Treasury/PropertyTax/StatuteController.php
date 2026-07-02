<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StatuteController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/statutes';

    protected const ROUTE_PREFIX = 'private.treasury.property_tax_settings.statutes';

    public function index(): Response
    {
        $filter_year = request('year');

        $statutes = Statute::query()
            ->withCount('rates')
            ->when($filter_year, fn ($q) => $q->where('applies_from_year', $filter_year))
            ->orderByDesc('applies_from_year')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['statutes' => $statutes]);
    }

    public function show(Statute $statute): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'statute' => $statute->load(['rates.filters', 'rates.caps']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'applies_from_year' => 'nullable|integer|min:2000|max:2100',
            'applies_to_year' => 'nullable|integer|min:2000|max:2100|gte:applies_from_year',
            'applies_from_month' => 'nullable|integer|min:1|max:12',
            'applies_to_month' => 'nullable|integer|min:1|max:12',
            'administrative_charge' => 'nullable|numeric|min:0',
            'has_incentive_discount_on_debt' => 'boolean',
            'interest_start_year' => 'nullable|integer|min:2000|max:2100',
            'interest_start_month' => 'nullable|integer|min:1|max:12',
        ]);

        Statute::create($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Estatuto creado correctamente.');
    }

    public function edit(Statute $statute): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', ['statute' => $statute]);
    }

    public function update(Request $request, Statute $statute): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'applies_from_year' => 'nullable|integer|min:2000|max:2100',
            'applies_to_year' => 'nullable|integer|min:2000|max:2100|gte:applies_from_year',
            'applies_from_month' => 'nullable|integer|min:1|max:12',
            'applies_to_month' => 'nullable|integer|min:1|max:12',
            'administrative_charge' => 'nullable|numeric|min:0',
            'has_incentive_discount_on_debt' => 'boolean',
            'interest_start_year' => 'nullable|integer|min:2000|max:2100',
            'interest_start_month' => 'nullable|integer|min:1|max:12',
        ]);

        $statute->update($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Estatuto actualizado correctamente.');
    }

    public function activeToggle(Statute $statute): RedirectResponse
    {
        $statute->toggleActive();

        return back();
    }

    public function destroy(Statute $statute): RedirectResponse
    {
        $statute->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Estatuto eliminado correctamente.');
    }
}
