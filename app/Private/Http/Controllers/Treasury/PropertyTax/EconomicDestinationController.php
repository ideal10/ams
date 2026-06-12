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
    protected const INERTIA_PREFIX = 'treasury/settings/EconomicDestination';

    protected const ROUTE_PREFIX = 'org.treasury.property_tax_settings.economic_destinations';

    public function index(): Response
    {
        $economicDestinations = EconomicDestination::query()
            ->withTrashed()
            ->paginate(15);

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'destinoEconomicos' => $economicDestinations,
        ]);
    }

    public function create()
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'codes' => 'required|array',
            'codes.*.id' => 'required|exists:property_tax_economic_destination_codes,id',
        ]);

        $economicDestination = EconomicDestination::create(['name' => $validated['name']]);

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function edit(EconomicDestination $economicDestination)
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', [
            'economicDestination' => $economicDestination
        ]);
    }

    public function update(Request $request, EconomicDestination $economicDestination)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $economicDestination->update(['name' => $validated['name']]);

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

    public function destroy(EconomicDestination $economicDestination)
    {
        $economicDestination->codes()->update(['destination_id' => null]);
        $economicDestination->forceDelete();

        return to_route(static::ROUTE_PREFIX.'.index');
    }
}
