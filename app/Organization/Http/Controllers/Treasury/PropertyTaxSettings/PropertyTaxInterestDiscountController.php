<?php

namespace App\Organization\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxInterestDiscount;

class PropertyTaxInterestDiscountController extends Controller
{
    protected const INERTIA_PREFIX = 'Treasury/PropertyTaxSettings/InterestDiscount';
    protected const ROUTE_PREFIX = 'org.treasury.property_tax_settings.interest_discounts';

    public function index(): Response
    {
        $interestDiscounts = PropertyTaxInterestDiscount::query()
            ->orderBy('applies_from_year')
            ->paginate(15);

        return Inertia::render(static::INERTIA_PREFIX . '/Index', ['interestDiscounts' => $interestDiscounts]);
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

    public function edit(PropertyTaxInterestDiscount $interestDiscount): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Edit', ['interestDiscount' => $interestDiscount]);
    }

    public function update(Request $request, PropertyTaxInterestDiscount $interestDiscount): RedirectResponse
    {
        $validated = $request->validate([
            'value' => 'required|numeric|min:0|max:100',
            'applies_from_year' => 'required|date_format:Y',
            'applies_to_year' => 'nullable|date_format:Y|after_or_equal:applies_from_year'
        ]);

        $interestDiscount->update($validated);

        return to_route(static::ROUTE_PREFIX . '.index');
    }

    public function destroy(PropertyTaxInterestDiscount $interestDiscount): RedirectResponse
    {
        $interestDiscount->forceDelete();

        return to_route(static::ROUTE_PREFIX . '.index')->with('success', 'Descuento interés eliminado correctamente.');
    }
}
