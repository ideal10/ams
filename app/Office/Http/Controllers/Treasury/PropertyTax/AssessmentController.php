<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Http\Controllers\Treasury\PropertyTax\Concerns\FlashesCalculationErrors;
use App\Office\Http\Controllers\Treasury\PropertyTax\Concerns\HasPropertyTaxLookups;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Services\Treasury\PropertyTaxCalculationService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class AssessmentController extends Controller
{
    use FlashesCalculationErrors, HasPropertyTaxLookups;

    protected const INERTIA_PREFIX = 'treasury/assessments';

    public function __construct(
        protected PropertyTaxCalculationService $taxService,
    ) {}

    public function index(Property $property): Response
    {
        $assessments = $property->assessments()
            ->orderByDesc('fiscal_year')
            ->get();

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
            return $this->backWithCalculationError($e);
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
