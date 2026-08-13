<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\PropertyTax\ConceptCapType;
use App\Private\Models\Treasury\PropertyTax\ConceptCap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConceptCapController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/concept-caps';

    protected const ROUTE_PREFIX = 'private.treasury.property_tax_settings.concept_caps';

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
        ]);

        ConceptCap::create([
            'type' => $request->input('type'),
            'values' => [(float) $request->input('percentage')],
            'priority' => $request->input('priority'),
        ]);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Tope de tarifa creado correctamente.');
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
        ]);

        $concept_cap->update([
            'type' => $request->input('type'),
            'values' => [(float) $request->input('percentage')],
            'priority' => $request->input('priority'),
        ]);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Tope de tarifa actualizado correctamente.');
    }

    public function debug(ConceptCap $concept_cap, Request $request): JsonResponse
    {
        $baseAmount = (float) $request->input('base_amount', 0);
        $previousAmount = (float) $request->input('previous_amount', 0);
        $isNewConstruction = (bool) $request->input('is_new_construction', false);
        $economicDestinationCode = $request->input('economic_destination_code', '');

        $type = ConceptCapType::from($concept_cap->type);
        $percentage = (float) ($concept_cap->values[0] ?? 0);
        $original = $baseAmount;
        $applied = false;
        $skippedReason = null;

        if ($previousAmount <= 0 && in_array($type, [ConceptCapType::PREV_AMOUNT_PERCENTAGE, ConceptCapType::PREV_AMOUNT_PERCENTAGE_INCREASE, ConceptCapType::LAW44_OF_1990, ConceptCapType::LAW1995_OF_2019])) {
            $skippedReason = 'Sin monto del año anterior.';
        } elseif ($isNewConstruction && in_array($type, [ConceptCapType::LAW44_OF_1990, ConceptCapType::LAW1995_OF_2019])) {
            $skippedReason = 'Predio de nueva construcción — tope no aplica.';
        } elseif ($type === ConceptCapType::LAW1995_OF_2019 && in_array($economicDestinationCode, ['R', 'S'], true)) {
            $skippedReason = 'Predio residencial o VIS — Ley 1995 no aplica.';
        } else {
            $capAmount = match ($type) {
                ConceptCapType::PREV_AMOUNT_PERCENTAGE => $previousAmount * ($percentage / 100),
                ConceptCapType::PREV_AMOUNT_PERCENTAGE_INCREASE,
                ConceptCapType::LAW44_OF_1990,
                ConceptCapType::LAW1995_OF_2019 => $previousAmount + ($previousAmount * ($percentage / 100)),
            };

            if ($baseAmount > $capAmount) {
                $baseAmount = $capAmount;
                $applied = true;
            }
        }

        return response()->json([
            'applied' => $applied,
            'original' => round($original, 2),
            'capped' => round($baseAmount, 2),
            'reduction' => round($original - $baseAmount, 2),
            'skipped_reason' => $skippedReason,
        ]);
    }

    public function destroy(ConceptCap $concept_cap): RedirectResponse
    {
        $concept_cap->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Tope de tarifa eliminado correctamente.');
    }
}
