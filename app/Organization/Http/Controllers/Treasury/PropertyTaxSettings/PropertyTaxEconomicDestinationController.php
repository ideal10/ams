<?php

namespace App\Organization\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxEconomicDestination;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxEconomicDestinationCode;

class PropertyTaxEconomicDestinationController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/property-tax-settings/PropertyTaxEconomicDestination';
    protected const ROUTE_PREFIX = 'org.treasury.property_tax_settings.economic_destinations';

    public function index(): Response
    {
        $economicDestinations = PropertyTaxEconomicDestination::query()
            ->withTrashed()
            ->paginate(15);

        return Inertia::render(static::INERTIA_PREFIX . '/Index', [
            'destinoEconomicos' => $economicDestinations
        ]);
    }

    public function create()
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Create', [
            'availableCodes' => PropertyTaxEconomicDestinationCode::available()
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'codes' => 'required|array',
            'codes.*.id' => 'required|exists:property_tax_economic_destination_codes,id'
        ]);

        $economicDestination = PropertyTaxEconomicDestination::create(['name' => $validated['name']]);

        // Assign all the selected codes to the economic destination.
        PropertyTaxEconomicDestinationCode::whereIn('id', array_column($validated['codes'], 'id'))
            ->update(['property_tax_economic_destination_id' => $economicDestination->id]);

        return to_route(static::ROUTE_PREFIX . '.index');
    }

    public function edit(PropertyTaxEconomicDestination $economicDestination)
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Edit', [
            'economicDestination' => $economicDestination,
            'codes' => PropertyTaxEconomicDestinationCode::all()
        ]);
    }

    public function update(Request $request, PropertyTaxEconomicDestination $economicDestination)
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
            PropertyTaxEconomicDestinationCode::find($code['id'])?->update([
                'property_tax_economic_destination_id' =>
                    $code['is_selected'] ? $economicDestination->id : null
            ]);
        }

        return to_route(static::ROUTE_PREFIX . '.index');
    }

    public function trashedToggle(PropertyTaxEconomicDestination $economicDestination): RedirectResponse
    {
        if ($economicDestination->trashed()) {
            $economicDestination->restore();
        } else {
            $economicDestination->delete();
        }

        return back();
    }

    public function destroy(PropertyTaxEconomicDestination $economicDestination)
    {
        $economicDestination->codes()->update(['property_tax_economic_destination_id' => null]);
        $economicDestination->forceDelete();

        return to_route(static::ROUTE_PREFIX . '.index');
    }
}
