<?php

namespace App\Private\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\FiscalUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FiscalUnitController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/fiscal-units';

    protected const ROUTE_PREFIX = 'private.treasury.fiscal_units';

    public function index(Request $request): Response
    {
        $filter_search = $request->input('search');

        $fiscal_units = FiscalUnit::query()
            ->when($filter_search, fn ($q) => $q->where('name', 'like', "%{$filter_search}%"))
            ->paginate(10)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['fiscalUnits' => $fiscal_units]);
    }

    public function show(FiscalUnit $fiscal_unit): Response
    {
        $values = $fiscal_unit->values()
            ->latest()
            ->paginate(10, pageName: 'values');

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'fiscalUnit' => $fiscal_unit,
            'values' => $values,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);

        FiscalUnit::create($validated);

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function edit(FiscalUnit $fiscal_unit): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', ['fiscalUnit' => $fiscal_unit]);
    }

    public function update(Request $request, FiscalUnit $fiscal_unit): RedirectResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);

        $fiscal_unit->update($validated);

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function activeToggle(FiscalUnit $fiscal_unit): RedirectResponse
    {
        $fiscal_unit->toggleActive();

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function destroy(FiscalUnit $fiscal_unit): RedirectResponse
    {
        $fiscal_unit->delete();

        return to_route(static::ROUTE_PREFIX.'.index');
    }
}
