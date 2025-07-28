<?php

namespace App\Organization\Http\Controllers\Treasury\Property;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\Property;
use App\Organization\Models\Treasury\PropertyTaxAssessment;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateFilter;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateSetting;
use App\Organization\Services\Treasury\PropertyTaxAssessmentCalculator;
use App\Organization\Services\Treasury\PropertyTaxAssessmentCalculatorSettings;
use Illuminate\Support\Carbon;

class PropertyTaxAssessmentController extends Controller
{
    protected const INERTIA_PREFIX = 'Treasury/PropertyTaxAssessment';
    protected const ROUTE_PREFIX = 'org.treasury.properties.assessments';

    public function index(Request $request, Property $property)
    {
        $filter_id = $request->input('id');
        $filter_year = $request->input('year');

        $assessments = $property->assessments()->withTrashed()
            ->when($filter_id, fn ($q) => $q->where('id', $filter_id))
            ->when($filter_year, fn ($q) => $q->inYear($filter_year))
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX . '/Index', ['assessments' => $assessments]);
    }

    public function create(Property $property): Response
    {
        $record = $property->records()->inYear(now()->subYear()->year)->first();

        $calculator = PropertyTaxAssessmentCalculator::fromRecord($record);
        $calculator->initialize();

        dd($calculator->calculate());

        //return Inertia::render(static::INERTIA_PREFIX . '/Create');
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
