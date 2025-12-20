<?php

namespace App\Organization\Http\Controllers\Treasury\PropertyTaxSettings;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxInterestDiscount;

class PropertyTaxInterestDiscountController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/property-tax-settings/InterestDiscount';
    protected const ROUTE_PREFIX = 'org.treasury.property_tax_settings.interest_discounts';

    public function index(): Response
    {
        $filter_applies_from_year = request('applies_from_year');
        $filter_applies_to_year = request('applies_to_year');

        $interest_discounts = PropertyTaxInterestDiscount::query()
            ->orderByDesc('applies_from_year')
            ->when($filter_applies_from_year, fn ($q) => $q->where('applies_from_year', $filter_applies_from_year))
            ->when($filter_applies_to_year, fn ($q) => $q->where('applies_to_year', $filter_applies_to_year))
            ->withTrashed()
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX . '/Index', ['interestDiscounts' => $interest_discounts]);
    }

    public function create()
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'value' => 'required|numeric|min:0|max:100',
            'applies_from_year' => 'required|date_format:Y',
            'applies_to_year' => 'nullable|date_format:Y|after_or_equal:applies_from_year'
        ]);

        PropertyTaxInterestDiscount::create($validated);

        return to_route(static::ROUTE_PREFIX . '.index');
    }

    public function edit(PropertyTaxInterestDiscount $interest_discount): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Edit', ['interestDiscount' => $interest_discount]);
    }

    public function update(Request $request, PropertyTaxInterestDiscount $interest_discount): RedirectResponse
    {
        $validated = $request->validate([
            'value' => 'required|numeric|min:0|max:100',
            'applies_from_year' => 'required|date_format:Y',
            'applies_to_year' => 'nullable|date_format:Y|after_or_equal:applies_from_year'
        ]);

        $interest_discount->update($validated);

        return to_route(static::ROUTE_PREFIX . '.index');
    }

    public function trashedToggle(PropertyTaxInterestDiscount $interest_discount): RedirectResponse
    {
        if ($interest_discount->trashed()) {
            $interest_discount->restore();
        } else {
            $interest_discount->delete();
        }

        return to_route(static::ROUTE_PREFIX . '.index');
    }

    public function destroy(PropertyTaxInterestDiscount $interest_discount): RedirectResponse
    {
        $interest_discount->forceDelete();

        return to_route(static::ROUTE_PREFIX . '.index')->with('success', 'Descuento interés eliminado correctamente.');
    }
}
