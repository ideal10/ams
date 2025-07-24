<?php

namespace App\Organization\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\Property;
use App\Organization\Models\Treasury\PropertyTaxAssessment;

class PropertyTaxAssessmentController extends Controller
{
    protected const INERTIA_PREFIX = 'Treasury/PropertyTaxAssessment';
    protected const ROUTE_PREFIX = 'org.treasury.properties.assessments';

    public function index(Request $request, Property $property)
    {
        $perPage = $request->input('perPage', 15);
        $filterId = $request->input('id');
        $filterYear = $request->input('year');

        $assessments = $property->assessments()->withTrashed()
            ->when($filterId, fn ($q) => $q->where('id', $filterId))
            ->when($filterYear, fn ($q) => $q->inYear($filterYear))
            ->paginate($perPage)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX . '/Index', ['assessments' => $assessments]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Create');
    }

    public function show(PropertyTaxAssessment $assessment): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Show', ['assessment' => $assessment]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'applies_in_year' => 'required|date_format:Y',
            'applies_in_month' => 'required|integer|min:1|max:12',
            'late_rate' => 'required|numeric|min:0',
            'current_rate' => 'required|numeric|min:0'
        ]);

        Property::create($validated);

        return to_route('org.treasury.interest_rates.index');
    }

    public function edit(Property $Property): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Edit', ['Property' => $Property]);
    }

    public function update(Request $request, Property $Property): RedirectResponse
    {
        $validated = $request->validate([
            'applies_in_year' => 'required|date_format:Y',
            'applies_in_month' => 'required|integer|min:1|max:12',
            'late_rate' => 'required|numeric|min:0',
            'current_rate' => 'required|numeric|min:0'
        ]);

        $Property->update($validated);

        return to_route(static::ROUTE_PREFIX . '.index');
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
