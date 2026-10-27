<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Http\Controllers\Treasury\PropertyTax\Concerns\HasPropertyTaxLookups;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\ConceptCap;
use App\Private\Models\Treasury\PropertyTax\ConceptRateFilter;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ConceptController extends Controller
{
    use HasPropertyTaxLookups;

    protected const INERTIA_PREFIX = 'treasury/settings/concepts';

    protected const ROUTE_PREFIX = 'private.treasury.property_tax_settings.concepts';

    protected const RATE_FIELDS = [
        'value',
        'divisor',
        'applies_from_year',
        'applies_to_year',
        'applies_from_month',
        'applies_to_month',
    ];

    public function index(): Response
    {
        $filter_year = request('year');
        $filter_statute_id = request('statute_id');

        $concepts = Concept::query()
            ->with(['statute', 'rates'])
            ->leftJoin('property_tax_concept_rates', 'property_tax_concept_rates.concept_id', '=', 'property_tax_concepts.id')
            ->select('property_tax_concepts.*')
            ->when($filter_year, fn ($q) => $q->where('property_tax_concept_rates.applies_from_year', $filter_year))
            ->when($filter_statute_id, fn ($q) => $q->where('statute_id', $filter_statute_id))
            ->orderBy('statute_id')
            ->orderBy('property_tax_concept_rates.applies_from_year')
            ->paginate(15)
            ->withQueryString();

        $statutes = Statute::orderBy('name')->get(['id', 'name']);

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'concepts' => $concepts,
            'statutes' => $statutes,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', array_merge(
            [
                'statutes' => Statute::orderBy('name')->get(['id', 'name']),
                'concepts' => Concept::orderBy('type')->get(['id', 'type', 'statute_id']),
                'conceptRateFilters' => ConceptRateFilter::orderBy('type')->get(['id', 'type', 'values']),
                'conceptCaps' => ConceptCap::orderBy('priority')->get(['id', 'type', 'values', 'priority']),
                'preselectedStatuteId' => request()->integer('statute_id') ?: null,
            ],
            $this->propertyTaxLookups(),
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:property,fire_department,environmental,street_lighting',
            'value' => 'required|numeric|min:0',
            'min_value' => 'nullable|numeric|min:0',
            'divisor' => 'nullable|numeric|min:0.01',
            'applies_from_year' => 'nullable|integer|min:2000|max:2100',
            'applies_to_year' => 'nullable|integer|min:2000|max:2100',
            'applies_from_month' => 'nullable|integer|min:1|max:12',
            'applies_to_month' => 'nullable|integer|min:1|max:12',
            'has_incentive_discount' => 'boolean',
            'has_interest' => 'boolean',
            'has_interest_discount' => 'boolean',
            'statute_id' => 'required|exists:property_tax_statutes,id',
            'parent_concept_id' => 'nullable|exists:property_tax_concepts,id',
            'parent_concept_type' => 'nullable|string|in:property,fire_department,environmental,street_lighting',
            'filter_ids' => 'nullable|array',
            'filter_ids.*' => 'exists:property_tax_concept_rate_filters,id',
            'cap_ids' => 'nullable|array',
            'cap_ids.*' => 'exists:property_tax_concept_caps,id',
        ]);

        $concept = Concept::create(Arr::except($validated, [...static::RATE_FIELDS, 'filter_ids', 'cap_ids']));
        $rate = $concept->rates()->create(Arr::only($validated, static::RATE_FIELDS));
        $rate->filters()->sync($validated['filter_ids'] ?? []);
        $concept->caps()->sync($validated['cap_ids'] ?? []);

        return to_route('private.treasury.property_tax_settings.statutes.show', $validated['statute_id'])
            ->with('private.success', 'Concepto creado correctamente.');
    }

    public function edit(Concept $concept): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', array_merge(
            [
                'concept' => $concept->load(['statute', 'caps', 'rates.filters']),
                'statutes' => Statute::orderBy('name')->get(['id', 'name']),
                'concepts' => Concept::where('id', '!=', $concept->id)->orderBy('type')->get(['id', 'type', 'statute_id']),
                'conceptCaps' => ConceptCap::orderBy('priority')->get(['id', 'type', 'values', 'priority']),
            ],
            $this->propertyTaxLookups(),
        ));
    }

    public function update(Request $request, Concept $concept): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:property,fire_department,environmental,street_lighting',
            'min_value' => 'nullable|numeric|min:0',
            'has_incentive_discount' => 'boolean',
            'has_interest' => 'boolean',
            'has_interest_discount' => 'boolean',
            'statute_id' => 'required|exists:property_tax_statutes,id',
            'parent_concept_id' => ['nullable', 'exists:property_tax_concepts,id', Rule::notIn([$concept->id])],
            'parent_concept_type' => 'nullable|string|in:property,fire_department,environmental,street_lighting',
            'cap_ids' => 'nullable|array',
            'cap_ids.*' => 'exists:property_tax_concept_caps,id',
        ]);

        $concept->update(Arr::except($validated, ['cap_ids']));
        $concept->caps()->sync($validated['cap_ids'] ?? []);

        return to_route('private.treasury.property_tax_settings.statutes.show', $concept->statute_id)
            ->with('private.success', 'Concepto actualizado correctamente.');
    }

    public function activeToggle(Concept $concept): RedirectResponse
    {
        $concept->toggleActive();

        return back();
    }

    public function destroy(Concept $concept): RedirectResponse
    {
        $concept->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Concepto eliminado correctamente.');
    }
}
