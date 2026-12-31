<?php

namespace App\Office\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Enums\Treasury\PropertyTax\RateSettingType;
use App\Office\Models\Treasury\PropertyTax\ConceptRate;
use App\Office\Services\Financiero\Bridge\Inbound\InboundAnswer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConceptController extends Controller
{
    /**
     * Effective environmental ("ambiental") rate for a fiscal year —
     * replaces financiero's legacy `estatutos.ambiental_predial`/
     * `ambiental_tarifa`/`ambiental_tasa`/`vigencia_hasta` lookup. Legacy code
     * applied a single environmental rate uniformly to every property for a
     * given year (never varying it per property), so this mirrors that
     * year-scoped, non-property-specific lookup rather than resolving full
     * per-record concept filters.
     */
    public function environmental(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'fiscal_year' => 'required|integer',
        ]);

        $conceptRate = ConceptRate::query()
            ->whereHas('concept', fn ($q) => $q->where('type', RateSettingType::ENVIRONMENTAL->value))
            ->inYearRange($validated['fiscal_year'])
            ->with('concept')
            ->first();

        if (! $conceptRate) {
            return InboundAnswer::refused('data.document_missing', 'AMS no tiene una tarifa ambiental para esta vigencia.', ['data' => null])->toResponse();
        }

        return response()->json([
            'rate' => $conceptRate->value,
            'divisor' => $conceptRate->divisor,
            // Legacy `ambiental_predial`: true means the rate applies as a
            // percentage of the already-computed property charge; false
            // means it applies as a per-mille of the appraisal value.
            'basis' => $conceptRate->concept->parent_concept_type === RateSettingType::PROPERTY->value
                ? 'property_charge'
                : 'appraisal_value',
        ]);
    }
}
