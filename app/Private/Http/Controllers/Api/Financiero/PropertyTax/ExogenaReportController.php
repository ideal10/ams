<?php

namespace App\Private\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyOwner;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Colombian tax authority "exógena" (Form 1476) report — property, assessed
 * value, owner document, and economic destination per fiscal year.
 */
class ExogenaReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'fiscal_year' => 'required|integer',
        ]);

        $records = PropertyRecord::with(['property', 'property.assessments' => function ($q) use ($validated) {
            $q->inYear($validated['fiscal_year']);
        }])
            ->where('fiscal_year', $validated['fiscal_year'])
            ->where('address', '!=', '')
            ->get()
            ->map(function (PropertyRecord $record) use ($validated) {
                $mainOwner = PropertyOwner::where('property_id', $record->property_id)
                    ->where('fiscal_year', $validated['fiscal_year'])
                    ->where('is_main', true)
                    ->first();

                $assessment = $record->property->assessments->first();

                $ownerCount = PropertyOwner::where('property_id', $record->property_id)
                    ->where('fiscal_year', $validated['fiscal_year'])
                    ->count();

                return [
                    'cadastral_code' => $record->property->cadastral_code,
                    'owner_identification_number' => $mainOwner?->identification_number,
                    'address' => $record->address,
                    'appraisal_value' => ($appraisal = $assessment?->total_value ?? $record->appraisal_value) === null
                        ? null
                        : MoneyFactory::toWholeUnitDecimalString($appraisal),
                    'rate_per_mille' => $record->rate_per_mille,
                    'registration_number' => $record->property->registration_number,
                    'economic_destination_code' => $record->economic_destination_code,
                    'property_type_id' => $record->property_type_id,
                    'stratum' => $record->stratum,
                    'owner_count' => max($ownerCount, 1),
                ];
            });

        return response()->json($records);
    }
}
