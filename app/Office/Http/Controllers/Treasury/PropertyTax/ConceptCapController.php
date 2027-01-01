<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Calculators\Treasury\PropertyTax\CalculationContext;
use App\Office\Callables\Treasury\PropertyTax\ConceptCapCallables;
use App\Office\Enums\Treasury\PropertyTax\ConceptCapType;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\ConceptCap;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Models\Treasury\PropertyType;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConceptCapController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/concept-caps';

    protected const ROUTE_PREFIX = 'office.treasury.property_tax_settings.concept_caps';

    protected const TYPE_LABELS = [
        ConceptCapType::PREV_AMOUNT_PERCENTAGE->value => '% del monto anterior',
        ConceptCapType::PREV_AMOUNT_PERCENTAGE_INCREASE->value => '% de incremento sobre monto anterior',
        ConceptCapType::LAW44_OF_1990->value => 'Ley 44 de 1990',
        ConceptCapType::LAW1995_OF_2019->value => 'Ley 1995 de 2019',
    ];

    public function index(): Response
    {
        $conceptCaps = ConceptCap::withCount('concepts')
            ->orderBy('priority')
            ->orderBy('type')
            ->get();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'conceptCaps' => $conceptCaps,
            'typeLabels' => static::TYPE_LABELS,
        ]);
    }

    /**
     * The cap's values: the percentage, plus the exempt destination codes when given. An update that
     * does not mention them keeps the ones the cap already has (e.g. from the DFU import).
     *
     * @param  array<int, mixed>|null  $current
     * @return array<int, mixed>
     */
    private function capValues(Request $request, ?array $current = null): array
    {
        $values = [(float) $request->input('percentage')];

        if ($request->has('exempt_destination_codes')) {
            $values[] = array_values($request->input('exempt_destination_codes') ?? []);
        } elseif (isset($current[1])) {
            $values[] = $current[1];
        }

        return $values;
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
            'type' => 'required|string|in:'.implode(',', array_column(ConceptCapType::cases(), 'value')),
            'percentage' => 'required|numeric|min:0',
            'priority' => 'required|integer|min:1',
            'exempt_destination_codes' => 'nullable|array',
            'exempt_destination_codes.*' => 'string|max:5',
        ]);

        ConceptCap::create([
            'type' => $request->input('type'),
            'values' => $this->capValues($request),
            'priority' => $request->input('priority'),
        ]);

        return to_route(static::ROUTE_PREFIX.'.index')->with('office.success', 'Tope de tarifa creado correctamente.');
    }

    public function edit(ConceptCap $concept_cap): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', [
            'typeLabels' => static::TYPE_LABELS,
            'conceptCap' => $concept_cap,
        ]);
    }

    public function update(Request $request, ConceptCap $concept_cap): RedirectResponse
    {
        $request->validate([
            'type' => 'required|string|in:'.implode(',', array_column(ConceptCapType::cases(), 'value')),
            'percentage' => 'required|numeric|min:0',
            'priority' => 'required|integer|min:1',
            'exempt_destination_codes' => 'nullable|array',
            'exempt_destination_codes.*' => 'string|max:5',
        ]);

        $concept_cap->update([
            'type' => $request->input('type'),
            'values' => $this->capValues($request, $concept_cap->values),
            'priority' => $request->input('priority'),
        ]);

        return to_route(static::ROUTE_PREFIX.'.index')->with('office.success', 'Tope de tarifa actualizado correctamente.');
    }

    /**
     * Simulate this cap against synthetic, in-memory scalars from the debug form — never persisted,
     * never hitting the database — by calling the real `ConceptCapCallables` callable and its
     * `conditions()` diagnostics, so the simulation can never drift from production behavior.
     */
    public function debug(ConceptCap $concept_cap, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'base_amount' => 'nullable|numeric|min:0',
            'previous_amount' => 'nullable|numeric|min:0',
            'is_new_construction' => 'boolean',
            'economic_destination_code' => 'nullable|string|max:20',
            'is_large_rural_property' => 'boolean',
            'previous_year_bound_law44' => 'boolean',
            'applies_backlog' => 'boolean',
        ]);

        $baseAmount = (float) ($validated['base_amount'] ?? 0);
        $previousAmount = (float) ($validated['previous_amount'] ?? 0);
        $isNewConstruction = (bool) ($validated['is_new_construction'] ?? false);
        $economicDestinationCode = $validated['economic_destination_code'] ?? '';
        $isLargeRuralProperty = (bool) ($validated['is_large_rural_property'] ?? false);
        $previousYearBoundLaw44 = (bool) ($validated['previous_year_bound_law44'] ?? false);
        $appliesBacklog = (bool) ($validated['applies_backlog'] ?? false);

        $type = $concept_cap->type;
        $currentYear = LocalDate::at()->year;

        $concept = new Concept([
            'type' => 'debug',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
        ]);

        $record = new PropertyRecord([
            'fiscal_year' => $currentYear,
            'built_area' => 50.0,
            'hectares' => $isLargeRuralProperty ? 100.0 : 0.0,
            'economic_destination_code' => $economicDestinationCode,
        ]);
        $record->setRelation('property_type', $isLargeRuralProperty ? new PropertyType(['code' => '00']) : null);

        $previousAssessment = null;

        if ($previousAmount > 0) {
            $previousDetail = new AssessmentDetail([
                'type' => 'debug',
                'net_value' => MoneyFactory::fromDecimalString((string) $previousAmount),
                'applied_caps' => $previousYearBoundLaw44 ? [['type' => ConceptCapType::LAW44_OF_1990->value]] : [],
            ]);

            $previousRecord = new PropertyRecord(['built_area' => $isNewConstruction ? 0.0 : 50.0]);

            $previousAssessment = new Assessment;
            $previousAssessment->fiscal_year = $currentYear - 1;
            $previousAssessment->setRelation('record', $previousRecord);
            $previousAssessment->setRelation('details', collect([$previousDetail]));
        }

        $context = new CalculationContext(
            record: $record,
            statute: new Statute(['name' => 'Debug', 'applies_backlog' => $appliesBacklog]),
            concepts: [],
            interestEnabled: false,
            incentiveDiscountEnabled: false,
            interestDiscountEnabled: false,
            incentiveDiscount: null,
            interestDiscount: null,
            interestCalculator: null,
            now: now(),
            to: null,
            previousAssessment: $previousAssessment,
        );

        $conditions = ConceptCapCallables::conditions($type, $concept_cap->values, $concept, $context);

        $value = MoneyFactory::fromDecimalString((string) $baseAmount);
        $callable = $type->callable();
        $applied = (bool) $callable($value, $concept_cap->values, $concept, $context);
        $capped = (float) MoneyFactory::toDecimalString($value);

        return response()->json([
            'applied' => $applied,
            'original' => round($baseAmount, 2),
            'capped' => round($capped, 2),
            'reduction' => round($baseAmount - $capped, 2),
            'conditions' => $conditions,
        ]);
    }

    public function destroy(ConceptCap $concept_cap): RedirectResponse
    {
        $concept_cap->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('office.success', 'Tope de tarifa eliminado correctamente.');
    }
}
