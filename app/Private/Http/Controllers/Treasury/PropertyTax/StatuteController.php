<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\PropertyTax\ConceptRateFilterType;
use App\Private\Models\Treasury\FiscalUnitRange;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\ConceptRateFilter;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Models\Treasury\PropertyType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StatuteController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/statutes';

    protected const ROUTE_PREFIX = 'private.treasury.property_tax_settings.statutes';

    public function index(): Response
    {
        $filter_year = request('year');

        $statutes = Statute::query()
            ->withCount('concepts')
            ->when($filter_year, fn ($q) => $q->where('applies_from_year', $filter_year))
            ->orderByDesc('applies_from_year')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['statutes' => $statutes]);
    }

    public function show(Statute $statute): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'statute' => $statute->load(['concepts.caps', 'concepts.rates.filters']),
            'propertyTypes' => PropertyType::orderBy('name')->get(['id', 'name', 'code']),
            'economicDestinations' => EconomicDestination::orderBy('name')->get(['id', 'name']),
            'fiscalUnitRanges' => FiscalUnitRange::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'applies_from_year' => 'nullable|integer|min:2000|max:2100',
            'applies_to_year' => 'nullable|integer|min:2000|max:2100|gte:applies_from_year',
            'applies_from_month' => 'nullable|integer|min:1|max:12',
            'applies_to_month' => 'nullable|integer|min:1|max:12',
            'administrative_charge' => 'nullable|numeric|min:0',
            'has_incentive_discount_on_debt' => 'boolean',
            'interest_start_year' => 'nullable|integer|min:2000|max:2100',
            'interest_start_month' => 'nullable|integer|min:1|max:12',
        ]);

        $statute = Statute::create($validated);

        return to_route(static::ROUTE_PREFIX.'.show', $statute)->with('private.success', 'Estatuto creado correctamente.');
    }

    public function edit(Statute $statute): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', ['statute' => $statute]);
    }

    public function update(Request $request, Statute $statute): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'applies_from_year' => 'nullable|integer|min:2000|max:2100',
            'applies_to_year' => 'nullable|integer|min:2000|max:2100|gte:applies_from_year',
            'applies_from_month' => 'nullable|integer|min:1|max:12',
            'applies_to_month' => 'nullable|integer|min:1|max:12',
            'administrative_charge' => 'nullable|numeric|min:0',
            'has_incentive_discount_on_debt' => 'boolean',
            'interest_start_year' => 'nullable|integer|min:2000|max:2100',
            'interest_start_month' => 'nullable|integer|min:1|max:12',
        ]);

        $statute->update($validated);

        return to_route(static::ROUTE_PREFIX.'.show', $statute)->with('private.success', 'Estatuto actualizado correctamente.');
    }

    public function debug(Statute $statute, Request $request): JsonResponse
    {
        $year = $request->integer('year', (int) now()->format('Y'));
        $appraisal = (float) $request->input('appraisal', 0);

        $mockRecord = (new PropertyRecord)->forceFill([
            'stratum' => $request->integer('stratum'),
            'property_type_id' => $request->integer('property_type_id') ?: null,
            'economic_destination_id' => $request->integer('economic_destination_id') ?: null,
            'economic_destination_code' => $request->input('economic_destination_code'),
            'appraisal_value' => $appraisal,
        ]);

        $concepts = $statute->concepts()
            ->with(['caps', 'rates' => fn ($q) => $q
                ->where('applies_from_year', '<=', $year)
                ->where(fn ($q) => $q->whereNull('applies_to_year')->orWhere('applies_to_year', '>=', $year))
                ->with('filters'),
            ])
            ->whereHas('rates', fn ($q) => $q
                ->where('applies_from_year', '<=', $year)
                ->where(fn ($q) => $q->whereNull('applies_to_year')->orWhere('applies_to_year', '>=', $year))
            )
            ->orderBy('type')
            ->get();

        $results = $concepts->map(function (Concept $concept) use ($mockRecord, $appraisal) {
            $rate = $concept->rates->first();

            $filterResults = $rate->filters->map(function (ConceptRateFilter $filter) use ($mockRecord) {
                $type = ConceptRateFilterType::from($filter->type);
                $matched = ($type->callable())($filter->values, $mockRecord);

                return [
                    'id' => $filter->id,
                    'type' => $filter->type,
                    'values' => $filter->values,
                    'matched' => $matched,
                ];
            })->values()->all();

            $allFiltersMatch = collect($filterResults)->every(fn ($f) => $f['matched']);
            $effectiveRate = ($rate->divisor ?? 0) > 0 ? $rate->value / $rate->divisor : (float) $rate->value;
            $baseTax = $appraisal * $effectiveRate;

            return [
                'id' => $concept->id,
                'type' => $concept->type,
                'value' => $rate->value,
                'divisor' => $rate->divisor,
                'effective_rate' => round($effectiveRate, 8),
                'filters' => $filterResults,
                'caps' => $concept->caps->map(fn ($c) => [
                    'id' => $c->id,
                    'type' => $c->type,
                    'values' => $c->values,
                    'priority' => $c->priority,
                ])->values()->all(),
                'all_filters_match' => $allFiltersMatch,
                'would_apply' => $allFiltersMatch,
                'base_tax' => round($baseTax, 2),
            ];
        });

        return response()->json([
            'year' => $year,
            'appraisal' => $appraisal,
            'rates' => $results->values()->all(),
        ]);
    }

    public function activeToggle(Statute $statute): RedirectResponse
    {
        $statute->toggleActive();

        return back();
    }

    public function destroy(Statute $statute): RedirectResponse
    {
        $statute->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Estatuto eliminado correctamente.');
    }
}
