<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\PropertyTax\EconomicDestinationCode;

class EconomicDestinationController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/EconomicDestination';
    protected const ROUTE_PREFIX = 'org.treasury.property_tax_settings.economic_destinations';

    public function index(): Response
    {
        $economicDestinations = EconomicDestination::query()
            ->withTrashed()
            ->paginate(15);

        return Inertia::render(static::INERTIA_PREFIX . '/Index', [
            'destinoEconomicos' => $economicDestinations
        ]);
    }

    public function create()
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Create', [
            'availableCodes' => EconomicDestinationCode::available()
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'codes' => 'required|array',
            'codes.*.id' => 'required|exists:property_tax_economic_destination_codes,id'
        ]);

        $economicDestination = EconomicDestination::create(['name' => $validated['name']]);

        // Assign all the selected codes to the economic destination.
        EconomicDestinationCode::whereIn('id', array_column($validated['codes'], 'id'))
            ->update(['property_tax_economic_destination_id' => $economicDestination->id]);

        return to_route(static::ROUTE_PREFIX . '.index');
    }

    public function edit(EconomicDestination $economicDestination)
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Edit', [
            'economicDestination' => $economicDestination,
            'codes' => EconomicDestinationCode::all()
        ]);
    }

    public function update(Request $request, EconomicDestination $economicDestination)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'codes' => 'required|array',
            'codes.*.id' => 'required|exists:property_tax_economic_destination_codes,id',
            'codes.*.is_selected' => 'required|boolean',
        ]);

        $economicDestination->update(['name' => $validated['name']]);

        // Assign all the newly selected codes to the economic destination.
        // And remove the ones that were deselected.
        foreach ($validated['codes'] as $code) {
            EconomicDestinationCode::find($code['id'])?->update([
                'property_tax_economic_destination_id' =>
                    $code['is_selected'] ? $economicDestination->id : null
            ]);
        }

        return to_route(static::ROUTE_PREFIX . '.index');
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
        $economicDestination->codes()->update(['property_tax_economic_destination_id' => null]);
        $economicDestination->forceDelete();

        return to_route(static::ROUTE_PREFIX . '.index');
    }
}
