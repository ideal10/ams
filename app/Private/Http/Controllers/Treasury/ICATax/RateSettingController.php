<?php

namespace App\Private\Http\Controllers\Treasury\ICATax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\ICATax\RateSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RateSettingController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/ica-tax-settings/rate-settings';

    protected const ROUTE_PREFIX = 'private.treasury.ica_tax_settings.rate_settings';

    public function index(): Response
    {
        $filter_year = request('year');

        $rateSettings = RateSetting::query()
            ->when($filter_year, fn ($q) => $q->where('applies_from_year', $filter_year))
            ->orderByDesc('applies_from_year')
            ->orderBy('type')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['rateSettings' => $rateSettings]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:commercial,industrial,services',
            'value' => 'required|numeric|min:0',
            'applies_from_year' => 'required|integer|min:2000|max:2100',
            'applies_to_year' => 'nullable|integer|min:2000|max:2100|gte:applies_from_year',
            'legacy_concept_code' => 'nullable|string|max:255',
        ]);

        RateSetting::create($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Tarifa creada correctamente.');
    }

    public function edit(RateSetting $rate_setting): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', ['rateSetting' => $rate_setting]);
    }

    public function update(Request $request, RateSetting $rate_setting): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:commercial,industrial,services',
            'value' => 'required|numeric|min:0',
            'applies_from_year' => 'required|integer|min:2000|max:2100',
            'applies_to_year' => 'nullable|integer|min:2000|max:2100|gte:applies_from_year',
            'legacy_concept_code' => 'nullable|string|max:255',
        ]);

        $rate_setting->update($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Tarifa actualizada correctamente.');
    }

    public function activeToggle(RateSetting $rate_setting): RedirectResponse
    {
        $rate_setting->toggleActive();

        return back();
    }

    public function destroy(RateSetting $rate_setting): RedirectResponse
    {
        $rate_setting->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Tarifa eliminada correctamente.');
    }
}
