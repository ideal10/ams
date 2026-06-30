<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\InterestDiscount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InterestDiscountController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/interest-discounts';

    protected const ROUTE_PREFIX = 'private.treasury.property_tax_settings.interest_discounts';

    public function index(): Response
    {
        $filter_applies_from_year = request('applies_from_year');
        $filter_applies_to_year = request('applies_to_year');

        $interest_discounts = InterestDiscount::query()
            ->orderByDesc('applies_from_year')
            ->when($filter_applies_from_year, fn ($q) => $q->where('applies_from_year', $filter_applies_from_year))
            ->when($filter_applies_to_year, fn ($q) => $q->where('applies_to_year', $filter_applies_to_year))
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['interestDiscounts' => $interest_discounts]);
    }

    public function create()
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'value' => 'required|numeric|min:0|max:100',
            'applies_from_year' => 'required|date_format:Y',
            'applies_to_year' => 'nullable|date_format:Y|after_or_equal:applies_from_year',
        ]);

        InterestDiscount::create($validated);

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function edit(InterestDiscount $interest_discount): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', ['interestDiscount' => $interest_discount]);
    }

    public function update(Request $request, InterestDiscount $interest_discount): RedirectResponse
    {
        $validated = $request->validate([
            'value' => 'required|numeric|min:0|max:100',
            'applies_from_year' => 'required|date_format:Y',
            'applies_to_year' => 'nullable|date_format:Y|after_or_equal:applies_from_year',
        ]);

        $interest_discount->update($validated);

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function activeToggle(InterestDiscount $interest_discount): RedirectResponse
    {
        $interest_discount->toggleActive();

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function destroy(InterestDiscount $interest_discount): RedirectResponse
    {
        $interest_discount->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Descuento interés eliminado correctamente.');
    }
}
