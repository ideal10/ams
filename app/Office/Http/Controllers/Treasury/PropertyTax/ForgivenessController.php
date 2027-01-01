<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Helpers\Treasury\AssessmentLiquidationTable;
use App\Office\Http\Controllers\Treasury\PropertyTax\Concerns\FlashesCalculationErrors;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Treasury\PropertyTaxSettlementDocumentService;
use App\Office\Support\LocalDate;
use App\Office\Support\Treasury\PropertyTax\PreviewedYears;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ForgivenessController extends Controller
{
    use FlashesCalculationErrors;

    protected const INERTIA_PREFIX = 'treasury/properties/forgiveness';

    protected const ROUTE_PREFIX = 'office.treasury.properties.forgiveness';

    public function __construct(
        protected PropertyTaxSettlementDocumentService $settlementService
    ) {}

    public function index(Request $request, ?Property $property = null): Response
    {
        if ($property) {
            $forgiveness = $property->forgiveness()
                ->with('creator:id,name')
                ->orderByDesc('created_at')
                ->paginate(15)
                ->withQueryString();

            return Inertia::render(static::INERTIA_PREFIX.'/Index', [
                'property' => $property,
                'forgiveness' => $forgiveness,
            ]);
        }

        $forgiveness = Forgiveness::query()
            ->search($request->string('search')->toString())
            ->with(['property.owners', 'property.records', 'creator:id,name'])
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('treasury/forgiveness/Index', [
            'forgiveness' => $forgiveness,
            'search' => $request->string('search')->toString(),
        ]);
    }

    public function create(Request $request, Property $property): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'property' => $property,
            ...$this->outstandingYears($property, PreviewedYears::from($request)),
        ]);
    }

    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'years' => 'required|array|min:1',
            'years.*' => 'integer',
            'document' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        try {
            $forgiveness = $this->settlementService->createForgiveness(
                $property,
                $validated['years'],
                $request->file('document'),
            );
        } catch (PropertyTaxCalculationException $e) {
            return $this->backWithCalculationError($e);
        }

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $forgiveness]);
    }

    public function show(Property $property, Forgiveness $forgiveness): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'yearRows' => AssessmentLiquidationTable::summaryRows($forgiveness->printedYearAmounts()),
            'forgiveness' => $forgiveness->load(['creator:id,name', 'assessments' => fn ($query) => $query->orderBy('fiscal_year')]),
        ]);
    }

    public function download(Property $property, Forgiveness $forgiveness, Request $request): HttpResponse
    {
        $latestRecord = $property->latest_record;
        $mainOwner = $property->owners()->mainAsOf(! empty($forgiveness->years) ? max($forgiveness->years) : LocalDate::at()->year)->first();

        return Pdf::view('pdf.treasury.property-tax.Forgiveness', [
            'property' => $property,
            'forgiveness' => $forgiveness->load(['creator', 'assessments' => fn ($query) => $query->orderBy('fiscal_year')]),
            'latest_record' => $latestRecord,
            'main_owner' => $mainOwner,
        ])
            ->driver('dompdf')
            ->name("prescripcion-{$forgiveness->consecutive}.pdf")
            ->toResponse($request);
    }

    public function downloadDocument(Property $property, Forgiveness $forgiveness): StreamedResponse
    {
        abort_if($forgiveness->document_path === null, 404);

        return Storage::download($forgiveness->document_path, $forgiveness->document_filename);
    }

    public function annul(Property $property, Forgiveness $forgiveness): RedirectResponse
    {
        $this->settlementService->annul($forgiveness);

        return back();
    }

    public function restore(Property $property, Forgiveness $forgiveness): RedirectResponse
    {
        try {
            $this->settlementService->restore($forgiveness);
        } catch (PropertyTaxCalculationException $e) {
            return $this->backWithCalculationError($e);
        }

        return back();
    }

    /**
     * @return array{outstandingYears: list<array<string, mixed>>, calculationError: string|null}
     */
    private function outstandingYears(Property $property, array $chosen = []): array
    {
        try {
            return ['outstandingYears' => $this->settlementService->outstandingYears($property, chosen: $chosen), 'calculationError' => null];
        } catch (PropertyTaxCalculationException $e) {
            return ['outstandingYears' => [], 'calculationError' => $e->getMessage()];
        }
    }
}
