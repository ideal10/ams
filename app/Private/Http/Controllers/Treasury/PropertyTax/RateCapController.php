<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\PropertyTax\RateCapType;
use App\Private\Models\Treasury\PropertyTax\RateCap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RateCapController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/rate-caps';

    protected const ROUTE_PREFIX = 'private.treasury.property_tax_settings.rate_caps';

    protected const TYPE_LABELS = [
        RateCapType::PREV_AMOUNT_PERCENTAGE->value => '% del monto anterior',
        RateCapType::PREV_AMOUNT_PERCENTAGE_INCREASE->value => '% de incremento sobre monto anterior',
        RateCapType::LAW44_OF_1990->value => 'Ley 44 de 1990',
        RateCapType::LAW1995_OF_2019->value => 'Ley 1995 de 2019',
    ];

    public function index(): Response
    {
        $rateCaps = RateCap::withCount('rates')
            ->orderBy('priority')
            ->orderBy('type')
            ->get();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'rateCaps' => $rateCaps,
            'typeLabels' => static::TYPE_LABELS,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'typeLabels' => static::TYPE_LABELS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'type' => 'required|string|in:'.implode(',', array_column(RateCapType::cases(), 'value')),
            'percentage' => 'required|numeric|min:0',
            'priority' => 'required|integer|min:1',
        ]);

        RateCap::create([
            'type' => $request->input('type'),
            'values' => [(float) $request->input('percentage')],
            'priority' => $request->input('priority'),
        ]);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Tope de tarifa creado correctamente.');
    }

    public function edit(RateCap $rate_cap): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', [
            'typeLabels' => static::TYPE_LABELS,
            'rateCap' => $rate_cap,
        ]);
    }

    public function update(Request $request, RateCap $rate_cap): RedirectResponse
    {
        $request->validate([
            'type' => 'required|string|in:'.implode(',', array_column(RateCapType::cases(), 'value')),
            'percentage' => 'required|numeric|min:0',
            'priority' => 'required|integer|min:1',
        ]);

        $rate_cap->update([
            'type' => $request->input('type'),
            'values' => [(float) $request->input('percentage')],
            'priority' => $request->input('priority'),
        ]);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Tope de tarifa actualizado correctamente.');
    }

    public function destroy(RateCap $rate_cap): RedirectResponse
    {
        $rate_cap->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Tope de tarifa eliminado correctamente.');
    }
}
