<?php

namespace App\Office\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\Property;
use App\Office\Services\Financiero\Bridge\Inbound\InboundAnswer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PropertySearchController extends Controller
{
    /**
     * Search properties, optionally including each property's assessment
     * for a given fiscal year (or its latest assessment when no year is
     * given) — covers financiero's various "property + address + owner +
     * assessment" legacy report queries in one endpoint.
     */
    public function index(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $search = $request->query('search');
        $fiscalYear = $request->query('fiscal_year');

        $properties = Property::query()
            ->search($search)
            ->with([
                'assessments' => function ($q) use ($fiscalYear) {
                    $fiscalYear ? $q->inYear($fiscalYear) : $q->orderByDesc('fiscal_year');
                },
                'records' => fn ($q) => $q->with(['property_type', 'economic_destination'])->latest(),
            ])
            ->paginate(15);

        return response()->json($properties);
    }

    /**
     * Deterministic property+owner+assessment lookup by cadastral code and
     * owner identification number — for legacy call sites that need a single
     * unambiguous match rather than the fuzzy OR-search `index()` provides.
     */
    public function lookup(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'cadastral_code' => 'required|string',
            'identification_number' => 'required|string',
        ]);

        $property = Property::query()
            ->where('cadastral_code', $validated['cadastral_code'])
            ->whereHas('owners', fn ($q) => $q->where('identification_number', $validated['identification_number']))
            ->with([
                'owners' => fn ($q) => $q->where('identification_number', $validated['identification_number']),
                'records' => fn ($q) => $q->latest()->with(['property_type', 'economic_destination']),
                'assessments' => fn ($q) => $q->orderByDesc('fiscal_year'),
            ])
            ->first();

        if (! $property) {
            return InboundAnswer::refused('data.document_missing', 'El predio no existe en AMS.', ['data' => null])->toResponse();
        }

        $owner = $property->owners->first();
        $record = $property->records->first();
        $assessment = $property->assessments->first();

        return response()->json([
            'id' => $property->id,
            'cadastral_code' => $property->cadastral_code,
            'identification_number' => $owner?->identification_number,
            'owner_name' => $owner?->name,
            'rate_per_mille' => $record?->rate_per_mille,
            'fiscal_year' => $assessment?->fiscal_year,
            'economic_destination' => $record?->economic_destination?->name,
            'property_type' => $record?->property_type?->name,
        ]);
    }

    /**
     * Unpaginated property+assessment listing for batch processes (e.g.
     * yearly income accrual), which need to walk every property rather than
     * search a subset of them.
     */
    public function bulkAssessments(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'fiscal_year' => 'required|integer',
        ]);

        $properties = Property::query()
            ->with(['assessments' => fn ($q) => $q->inYear($validated['fiscal_year'])])
            ->get();

        return response()->json($properties);
    }
}
