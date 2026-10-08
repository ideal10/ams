<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Http\Controllers\Treasury\PropertyTax\Concerns\HasPropertyTaxLookups;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Services\Treasury\PropertyTaxCalculationService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class AssessmentController extends Controller
{
    use HasPropertyTaxLookups;

    protected const INERTIA_PREFIX = 'treasury/assessments';

    public function __construct(
        protected PropertyTaxCalculationService $taxService,
    ) {}

    public function index(Property $property): Response
    {
        $assessments = $property->assessments()
            ->with('details')
            ->orderByDesc('fiscal_year')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'property' => $property,
            'assessments' => $assessments,
        ]);
    }

    public function create(Property $property): Response|RedirectResponse
    {
        try {
            $assessments = $this->taxService->calculate($property);
        } catch (PropertyTaxCalculationException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'property' => $property,
            'assessments' => $assessments,
            'preview' => true,
        ]);
    }

    public function show(Assessment $assessment): Response
    {
        $assessment->load('details', 'record.property');

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'assessment' => $assessment,
            'lookups' => $this->propertyTaxLookups(),
        ]);
    }
}
