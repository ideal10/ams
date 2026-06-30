<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Services\Treasury\PropertyTaxCalculationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AssessmentController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/assessments';

    protected const ROUTE_PREFIX = 'private.treasury.properties.assessments';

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

    public function create(PropertyTaxCalculationService $calculation_service, Property $property): RedirectResponse
    {
        try {
            $calculation_service->calculateAndPersist($property);
        } catch (PropertyTaxCalculationException $e) {
            return back()->withErrors(['error' => 'No se pudo liquidar el predio. Verifique que exista una tasa de interés configurada para la fecha actual y que el estatuto tributario esté vigente.']);
        }

        return to_route(static::ROUTE_PREFIX.'.index', $property);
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
