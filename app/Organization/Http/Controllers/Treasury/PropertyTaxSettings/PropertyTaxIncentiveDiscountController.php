<?php

namespace App\Organization\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxIncentiveDiscount;

class PropertyTaxIncentiveDiscountController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/property-tax-settings/IncentiveDiscount';
    protected const ROUTE_PREFIX = 'org.treasury.property_tax_settings.incentive_discounts';

    public function index(): Response
    {
        $incentiveDiscounts = PropertyTaxIncentiveDiscount::query()
            ->orderBy('applies_from_year')
            ->orderBy('applies_from_month')
            ->paginate(15);

        return Inertia::render(static::INERTIA_PREFIX . '/Index', ['incentiveDiscounts' => $incentiveDiscounts]);
    }

    public function create()
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'value' => 'required|numeric|min:0|max:100',
            'applies_from_month' => 'required|numeric|min:1|max:12',
            'applies_to_month' => 'required|numeric|min:1|max:12|gt:applies_from_month',
            'applies_from_year' => 'required|date_format:Y',
            'applies_to_year' => 'nullable|date_format:Y|after_or_equal:applies_from_year'
        ]);

        PropertyTaxIncentiveDiscount::create($validated);

        return to_route('descuentos.index');
    }

    public function edit(PropertyTaxIncentiveDiscount $incentiveDiscount): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Edit', ['incentiveDiscount' => $incentiveDiscount]);
    }

    public function update(Request $request, PropertyTaxIncentiveDiscount $incentiveDiscount): RedirectResponse
    {
        $validated = $request->validate([
            'value' => 'required|numeric|min:0|max:100',
            'applies_from_month' => 'required|numeric|min:1|max:12',
            'applies_to_month' => 'required|numeric|min:1|max:12|gt:applies_from_month',
            'applies_from_year' => 'required|date_format:Y',
            'applies_to_year' => 'nullable|date_format:Y|after_or_equal:applies_from_year'
        ]);

        $incentiveDiscount->update($validated);

        return to_route(static::ROUTE_PREFIX . '.index');
    }

    public function destroy(PropertyTaxIncentiveDiscount $incentiveDiscount): RedirectResponse
    {
        $incentiveDiscount->forceDelete();

        return to_route(static::ROUTE_PREFIX . '.index')->with('success', 'Descuento incentivo eliminado correctamente.');
    }
}
