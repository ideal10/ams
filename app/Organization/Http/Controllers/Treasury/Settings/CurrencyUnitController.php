<?php

namespace App\Organization\Http\Controllers\Treasury\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\Settings\CurrencyUnit;

class CurrencyUnitController extends Controller
{
    protected const INERTIA_PREFIX = 'Treasury/CurrencyUnit';
    protected const ROUTE_PREFIX = 'org.treasury.currency_units';

    public function index(Request $request): Response
    {
        $filter_search = $request->input('search');

        $currency_units = CurrencyUnit::query()
            ->when($filter_search, fn($q) => $q->where('name', 'like', "%{$filter_search}%"))
            ->withTrashed()
            ->paginate(10)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['currencyUnits' => $currency_units]);
    }

    public function show(CurrencyUnit $currency_unit): Response
    {
        $values = $currency_unit->values()
            ->latest()
            ->withTrashed()
            ->paginate(10, pageName: 'values');

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'currencyUnit' => $currency_unit,
            'values' => $values,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);

        CurrencyUnit::create($validated);

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function edit(CurrencyUnit $currency_unit): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', ['currencyUnit' => $currency_unit]);
    }

    public function update(Request $request, CurrencyUnit $currency_unit): RedirectResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);

        $currency_unit->update($validated);

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function trashedToggle(CurrencyUnit $currency_unit): RedirectResponse
    {
        if ($currency_unit->trashed()) {
            $currency_unit->restore();
        } else {
            $currency_unit->delete();
        }

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function destroy(CurrencyUnit $currency_unit): RedirectResponse
    {
        $currency_unit->forceDelete();

        return to_route(static::ROUTE_PREFIX.'.index');
    }
}
