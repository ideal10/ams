<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\PropertyTax\ConceptRateFilterType;
use App\Private\Models\Treasury\FiscalUnitRange;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\ConceptRateFilter;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\PropertyType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConceptRateFilterController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/concept-rate-filters';

    protected const ROUTE_PREFIX = 'private.treasury.property_tax_settings.concept_rate_filters';

    protected const TYPE_LABELS = [
        ConceptRateFilterType::STRATUM_MATCHES->value => 'Estrato coincide',
        ConceptRateFilterType::PROPERTY_TYPE_MATCHES->value => 'Tipo de predio',
        ConceptRateFilterType::ECONOMIC_DESTINATION_MATCHES->value => 'Destino económico',
        ConceptRateFilterType::ECONOMIC_DESTINATION_CODE_MATCHES->value => 'Código de destino económico',
        ConceptRateFilterType::APPRAISAL_IN_FISCAL_UNIT_RANGE->value => 'Avalúo en rango de unidad fiscal',
    ];

    public function index(): Response
    {
        $conceptRateFilters = ConceptRateFilter::withCount('conceptRates')
            ->orderBy('type')
            ->get();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'conceptRateFilters' => $conceptRateFilters,
            'typeLabels' => static::TYPE_LABELS,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', $this->formData());
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:'.implode(',', array_column(ConceptRateFilterType::cases(), 'value')),
            'values' => 'required|array',
        ]);

        ConceptRateFilter::create($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Filtro de tarifa creado correctamente.');
    }

    public function edit(ConceptRateFilter $concept_rate_filter): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', array_merge(
            $this->formData(),
            ['conceptRateFilter' => $concept_rate_filter],
        ));
    }

    public function update(Request $request, ConceptRateFilter $concept_rate_filter): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:'.implode(',', array_column(ConceptRateFilterType::cases(), 'value')),
            'values' => 'required|array',
        ]);

        $concept_rate_filter->update($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Filtro de tarifa actualizado correctamente.');
    }

    public function debug(ConceptRateFilter $concept_rate_filter, Request $request): JsonResponse
    {
        $type = ConceptRateFilterType::from($concept_rate_filter->type);

        $mockRecord = (new PropertyRecord)->forceFill([
            'stratum' => $request->integer('stratum'),
            'property_type_id' => $request->integer('property_type_id') ?: null,
            'economic_destination_id' => $request->integer('economic_destination_id') ?: null,
            'economic_destination_code' => $request->input('economic_destination_code'),
            'appraisal_value' => (float) $request->input('appraisal_value', 0),
        ]);

        $matched = ($type->callable())($concept_rate_filter->values, $mockRecord);

        return response()->json(['matched' => $matched]);
    }

    public function destroy(ConceptRateFilter $concept_rate_filter): RedirectResponse
    {
        $concept_rate_filter->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Filtro de tarifa eliminado correctamente.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function formData(): array
    {
        return [
            'typeLabels' => static::TYPE_LABELS,
            'propertyTypes' => PropertyType::orderBy('name')->get(['id', 'name', 'code']),
            'economicDestinations' => EconomicDestination::orderBy('name')->get(['id', 'name']),
            'fiscalUnitRanges' => FiscalUnitRange::orderBy('name')->get(['id', 'name']),
        ];
    }
}
