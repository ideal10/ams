<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Services\Treasury\PropertyTaxCalculationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PropertyAssessmentController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/assessments';

    protected const ROUTE_PREFIX = 'org.treasury.properties.assessments';

    public function index(Request $request, Property $property)
    {
        $filter_id = $request->input('id');
        $filter_year = $request->input('year');

        $assessments = $property->assessments()->withTrashed()
            ->orderByDesc('fiscal_year')
            ->when($filter_id, fn ($q) => $q->where('id', $filter_id))
            ->when($filter_year, fn ($q) => $q->inYear($filter_year))
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['assessments' => $assessments]);
    }

    public function create(PropertyTaxCalculationService $calculation_service, Property $property): JsonResponse
    {
        return response()->json($calculation_service->calculateAndPersist($property));
    }

    public function show(Assessment $assessment): Response
    {
        $details = $assessment->details()
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'assessment' => $assessment,
            'details' => $details,
        ]);
    }

    public function trashedToggle(Property $Property): RedirectResponse
    {
        if ($Property->trashed()) {
            $Property->restore();
        } else {
            $Property->delete();
        }

        return back();
    }

    public function destroy(Property $Property)
    {
        // TODO: forceDelete should go here if needed
    }
}
