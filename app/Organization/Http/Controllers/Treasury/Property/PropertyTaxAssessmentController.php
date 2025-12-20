<?php

namespace App\Organization\Http\Controllers\Treasury\Property;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\Property;
use App\Organization\Models\Treasury\PropertyTaxAssessment;
use App\Organization\Services\Treasury\PropertyTaxAssessmentCalculator;
use Illuminate\Http\JsonResponse;

class PropertyTaxAssessmentController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/property-tax-assessments';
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

        return Inertia::render(static::INERTIA_PREFIX . '/Index', ['assessments' => $assessments]);
    }

    public function create(Property $property): JsonResponse
    {
        $results = [];

        foreach ($property->records as $record) {
            $calculator = PropertyTaxAssessmentCalculator::fromRecord($record);
            $calculator->initialize();
            $calculator->calculate();
            $calculator->save();
            $results[] = $calculator->getResult();
        }

        return response()->json($results);
    }

    public function show(PropertyTaxAssessment $assessment): Response
    {
        $details = $assessment->details()
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX . '/Show', [
            'assessment' => $assessment,
            'details' => $details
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
