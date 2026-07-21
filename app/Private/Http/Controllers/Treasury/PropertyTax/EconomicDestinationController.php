<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EconomicDestinationController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/economic-destinations';

    protected const ROUTE_PREFIX = 'private.treasury.property_tax_settings.economic_destinations';

    public function index(): Response
    {
        $economicDestinations = EconomicDestination::query()
            ->withTrashed()
            ->paginate(15);

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'economicDestinations' => $economicDestinations,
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
        ]);

        EconomicDestination::create($validated);

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function edit(EconomicDestination $economicDestination): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', [
            'economicDestination' => $economicDestination,
        ]);
    }

    public function update(Request $request, EconomicDestination $economicDestination): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $economicDestination->update($validated);

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function trashedToggle(EconomicDestination $economicDestination): RedirectResponse
    {
        if ($economicDestination->trashed()) {
            $economicDestination->restore();
        } else {
            $economicDestination->delete();
        }

        return back();
    }
}
