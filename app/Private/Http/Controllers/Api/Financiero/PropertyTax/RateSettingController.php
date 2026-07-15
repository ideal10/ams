<?php

namespace App\Private\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\PropertyTax\RateSettingType;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RateSettingController extends Controller
{
    /**
     * Effective environmental ("ambiental") rate setting for a fiscal year —
     * replaces financiero's legacy `estatutos.ambiental_predial`/
     * `ambiental_tarifa`/`ambiental_tasa`/`vigencia_hasta` lookup. Legacy code
     * applied a single environmental rate uniformly to every property for a
     * given year (never varying it per property), so this mirrors that
     * year-scoped, non-property-specific lookup rather than resolving full
     * per-record rate-setting filters.
     */
    public function environmental(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'fiscal_year' => 'required|integer',
        ]);

        $rateSetting = RateSetting::query()
            ->where('type', RateSettingType::ENVIRONMENTAL->value)
            ->inYearRange($validated['fiscal_year'])
            ->first();

        if (! $rateSetting) {
            return response()->json(['data' => null], 404);
        }

        return response()->json([
            'rate' => $rateSetting->value,
            'divisor' => $rateSetting->divisor,
            // Legacy `ambiental_predial`: true means the rate applies as a
            // percentage of the already-computed property charge; false
            // means it applies as a per-mille of the appraisal value.
            'basis' => $rateSetting->parent_rate_type === RateSettingType::PROPERTY->value
                ? 'property_charge'
                : 'appraisal_value',
        ]);
    }
}
