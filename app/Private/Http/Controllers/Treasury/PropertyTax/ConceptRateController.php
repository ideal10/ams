<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Http\Controllers\Treasury\PropertyTax\Concerns\HasPropertyTaxLookups;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\ConceptRate;
use App\Private\Models\Treasury\PropertyTax\ConceptRateFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class ConceptRateController extends Controller
{
    use HasPropertyTaxLookups;

    protected const INERTIA_PREFIX = 'treasury/settings/concepts/rates';

    protected const ROUTE_PREFIX = 'private.treasury.property_tax_settings.concepts';

    protected const RATE_FIELDS = [
        'value',
        'divisor',
        'applies_from_year',
        'applies_to_year',
        'applies_from_month',
        'applies_to_month',
    ];

    public function create(Concept $concept): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', array_merge(
            ['concept' => $concept],
            $this->propertyTaxLookups(),
            ['conceptRateFilters' => ConceptRateFilter::orderBy('type')->get(['id', 'type', 'values'])],
        ));
    }

    public function store(Request $request, Concept $concept): RedirectResponse
    {
        $validated = $this->validated($request);

        $rate = $concept->rates()->create(Arr::only($validated, static::RATE_FIELDS));
        $rate->filters()->sync($validated['filter_ids'] ?? []);

        return to_route(static::ROUTE_PREFIX.'.edit', $concept)->with('private.success', 'Tarifa creada correctamente.');
    }

    public function edit(ConceptRate $rate): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', array_merge(
            ['concept' => $rate->concept, 'rate' => $rate->load('filters')],
            $this->propertyTaxLookups(),
            ['conceptRateFilters' => ConceptRateFilter::orderBy('type')->get(['id', 'type', 'values'])],
        ));
    }

    public function update(Request $request, ConceptRate $rate): RedirectResponse
    {
        $validated = $this->validated($request);

        $rate->update(Arr::only($validated, static::RATE_FIELDS));
        $rate->filters()->sync($validated['filter_ids'] ?? []);

        return to_route(static::ROUTE_PREFIX.'.edit', $rate->concept_id)->with('private.success', 'Tarifa actualizada correctamente.');
    }

    public function destroy(ConceptRate $rate): RedirectResponse
    {
        $conceptId = $rate->concept_id;
        $rate->delete();

        return to_route(static::ROUTE_PREFIX.'.edit', $conceptId)->with('private.success', 'Tarifa eliminada correctamente.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request): array
    {
        return $request->validate([
            'value' => 'required|numeric|min:0',
            'divisor' => 'nullable|numeric|min:0.01',
            'applies_from_year' => 'nullable|integer|min:2000|max:2100',
            'applies_to_year' => 'nullable|integer|min:2000|max:2100',
            'applies_from_month' => 'nullable|integer|min:1|max:12',
            'applies_to_month' => 'nullable|integer|min:1|max:12',
            'filter_ids' => 'nullable|array',
            'filter_ids.*' => 'exists:property_tax_concept_rate_filters,id',
        ]);
    }
}
