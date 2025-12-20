<?php

namespace App\Organization\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Organization\Models\Treasury\CurrencyUnitRange;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateSetting;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxEconomicDestination;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyType;

class PropertyTaxRateSettingController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/property-tax-settings/RateSetting';
    protected const ROUTE_PREFIX = 'org.treasury.property_tax_settings.rate_settings';

    public function index(): Response
    {
        $rateSettings = PropertyTaxRateSetting::query()
            ->with(['property_type', 'economic_destination', 'rate_filter'])
            ->orderBy('applies_from_year')
            ->orderBy('applies_to_year')
            ->paginate(15);

        return Inertia::render(static::INERTIA_PREFIX . '/Index', ['rateSettings' => $rateSettings]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Create', [
            'propertyTypes' => PropertyType::all(),
            'economicDestinations' => PropertyTaxEconomicDestination::all(),
            'currencyUnitRanges' => CurrencyUnitRange::all()
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'value' => 'required|numeric',
            'applies_from_year' => 'required|integer|min:2000|max:2100',
            'applies_to_year' => 'required|integer|min:2000|max:2100',
            'property_type_id' => 'required|exists:property_types,id',
            'property_tax_economic_destination_id' => 'required|exists:property_tax_economic_destinations,id',
            'rate_filter' => 'required|array',
            'rate_filter.id' => 'required|integer',
            'rate_filter.type' => 'required|string'
        ]);

        PropertyTaxRateSetting::create($validated);

        return to_route(static::ROUTE_PREFIX . '.index');
    }

    public function edit(PropertyTaxRateSetting $rateSetting): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Edit', [
            'rateSetting' => $rateSetting->load(['property_type', 'economic_destination', 'rate_filter'])
        ]);
    }

    public function update(Request $request, PropertyTaxRateSetting $rateSetting): RedirectResponse
    {
        $validated = $request->validate([
            'value' => 'required|numeric',
            'applies_from_year' => 'required|integer|min:2000|max:2100',
            'applies_to_year' => 'required|integer|min:2000|max:2100',
            'property_type_id' => 'required|exists:property_types,id',
            'property_tax_economic_destination_id' => 'required|exists:property_tax_economic_destinations,id',
            'rate_filter' => 'required|array',
            'rate_filter.id' => 'required|integer',
            'rate_filter.type' => 'required|string'
        ]);

        $rateSetting->update($validated);

        return to_route(static::ROUTE_PREFIX . '.index')->with('success', 'Actualizado correctamente.');
    }

    public function trashedToggle(PropertyTaxRateSetting $rateSetting): RedirectResponse
    {
        if ($rateSetting->trashed()) {
            $rateSetting->restore();
        } else {
            $rateSetting->delete();
        }

        return back();
    }

    public function destroy(PropertyTaxRateSetting $rateSetting)
    {
        $rateSetting->forceDelete();

        return to_route(static::ROUTE_PREFIX . '.index')->with('success', 'Eliminado correctamente.');
    }
}
