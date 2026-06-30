<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\IncentiveDiscount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IncentiveDiscountController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/incentive-discounts';

    protected const ROUTE_PREFIX = 'private.treasury.property_tax_settings.incentive_discounts';

    public function index(): Response
    {
        $filter_year = request('applies_from_year');

        $incentiveDiscounts = IncentiveDiscount::query()
            ->when($filter_year, fn ($q) => $q->where('applies_from_year', $filter_year))
            ->orderBy('applies_from_year')
            ->orderBy('applies_from_month')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['incentiveDiscounts' => $incentiveDiscounts]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'value' => 'required|numeric|min:0|max:100',
            'applies_from_month' => 'required|integer|min:1|max:12',
            'applies_to_month' => 'required|integer|min:1|max:12|gt:applies_from_month',
            'applies_from_year' => 'required|date_format:Y',
            'applies_to_year' => 'nullable|date_format:Y|after_or_equal:applies_from_year',
        ]);

        IncentiveDiscount::create($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Descuento incentivo creado correctamente.');
    }

    public function edit(IncentiveDiscount $incentive_discount): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', ['incentiveDiscount' => $incentive_discount]);
    }

    public function update(Request $request, IncentiveDiscount $incentive_discount): RedirectResponse
    {
        $validated = $request->validate([
            'value' => 'required|numeric|min:0|max:100',
            'applies_from_month' => 'required|integer|min:1|max:12',
            'applies_to_month' => 'required|integer|min:1|max:12|gt:applies_from_month',
            'applies_from_year' => 'required|date_format:Y',
            'applies_to_year' => 'nullable|date_format:Y|after_or_equal:applies_from_year',
        ]);

        $incentive_discount->update($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Descuento incentivo actualizado correctamente.');
    }

    public function activeToggle(IncentiveDiscount $incentive_discount): RedirectResponse
    {
        $incentive_discount->toggleActive();

        return back();
    }

    public function destroy(IncentiveDiscount $incentive_discount): RedirectResponse
    {
        $incentive_discount->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Descuento incentivo eliminado correctamente.');
    }
}
