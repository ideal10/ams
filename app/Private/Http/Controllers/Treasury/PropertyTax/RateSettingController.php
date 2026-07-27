<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\RateCap;
use App\Private\Models\Treasury\PropertyTax\RateFilter;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RateSettingController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/rate-settings';

    protected const ROUTE_PREFIX = 'private.treasury.property_tax_settings.rate_settings';

    public function index(): Response
    {
        $filter_year = request('year');
        $filter_statute_id = request('statute_id');

        $rateSettings = RateSetting::query()
            ->with(['statute'])
            ->when($filter_year, fn ($q) => $q->where('applies_from_year', $filter_year))
            ->when($filter_statute_id, fn ($q) => $q->where('statute_id', $filter_statute_id))
            ->orderBy('statute_id')
            ->orderBy('applies_from_year')
            ->paginate(15)
            ->withQueryString();

        $statutes = Statute::orderBy('name')->get(['id', 'name']);

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'rateSettings' => $rateSettings,
            'statutes' => $statutes,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'statutes' => Statute::orderBy('name')->get(['id', 'name']),
            'rateFilters' => RateFilter::orderBy('type')->get(['id', 'type', 'values']),
            'rateCaps' => RateCap::orderBy('priority')->get(['id', 'type', 'values', 'priority']),
            'preselectedStatuteId' => request()->integer('statute_id') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:property,fire_department,environmental,street_lighting',
            'value' => 'required|numeric|min:0',
            'min_value' => 'nullable|numeric|min:0',
            'divisor' => 'nullable|numeric|min:0.01',
            'applies_from_year' => 'required|integer|min:2000|max:2100',
            'applies_to_year' => 'nullable|integer|min:2000|max:2100|gte:applies_from_year',
            'applies_from_month' => 'required|integer|min:1|max:12',
            'applies_to_month' => 'nullable|integer|min:1|max:12',
            'has_incentive_discount' => 'boolean',
            'has_interest' => 'boolean',
            'has_interest_discount' => 'boolean',
            'statute_id' => 'required|exists:property_tax_statutes,id',
            'parent_rate_id' => 'nullable|exists:property_tax_rate_settings,id',
            'filter_ids' => 'nullable|array',
            'filter_ids.*' => 'exists:property_tax_rate_filters,id',
            'cap_ids' => 'nullable|array',
            'cap_ids.*' => 'exists:property_tax_rate_caps,id',
        ]);

        $rateSetting = RateSetting::create($validated);
        $rateSetting->filters()->sync($validated['filter_ids'] ?? []);
        $rateSetting->caps()->sync($validated['cap_ids'] ?? []);

        return to_route('private.treasury.property_tax_settings.statutes.show', $validated['statute_id'])
            ->with('private.success', 'Tarifa creada correctamente.');
    }

    public function edit(RateSetting $rate_setting): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', [
            'rateSetting' => $rate_setting->load(['statute', 'filters', 'caps']),
            'statutes' => Statute::orderBy('name')->get(['id', 'name']),
            'rateFilters' => RateFilter::orderBy('type')->get(['id', 'type', 'values']),
            'rateCaps' => RateCap::orderBy('priority')->get(['id', 'type', 'values', 'priority']),
        ]);
    }

    public function update(Request $request, RateSetting $rate_setting): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:property,fire_department,environmental,street_lighting',
            'value' => 'required|numeric|min:0',
            'min_value' => 'nullable|numeric|min:0',
            'divisor' => 'nullable|numeric|min:0.01',
            'applies_from_year' => 'required|integer|min:2000|max:2100',
            'applies_to_year' => 'nullable|integer|min:2000|max:2100|gte:applies_from_year',
            'applies_from_month' => 'required|integer|min:1|max:12',
            'applies_to_month' => 'nullable|integer|min:1|max:12',
            'has_incentive_discount' => 'boolean',
            'has_interest' => 'boolean',
            'has_interest_discount' => 'boolean',
            'statute_id' => 'required|exists:property_tax_statutes,id',
            'parent_rate_id' => 'nullable|exists:property_tax_rate_settings,id',
            'filter_ids' => 'nullable|array',
            'filter_ids.*' => 'exists:property_tax_rate_filters,id',
            'cap_ids' => 'nullable|array',
            'cap_ids.*' => 'exists:property_tax_rate_caps,id',
        ]);

        $rate_setting->update($validated);
        $rate_setting->filters()->sync($validated['filter_ids'] ?? []);
        $rate_setting->caps()->sync($validated['cap_ids'] ?? []);

        return to_route('private.treasury.property_tax_settings.statutes.show', $rate_setting->statute_id)
            ->with('private.success', 'Tarifa actualizada correctamente.');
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
