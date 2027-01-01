<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Helpers\Treasury\AssessmentLiquidationTable;
use App\Office\Http\Controllers\Treasury\PropertyTax\Concerns\FlashesCalculationErrors;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Services\Treasury\PropertyTaxSettlementDocumentService;
use App\Office\Support\LocalDate;
use App\Office\Support\Treasury\PropertyTax\PreviewedYears;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExemptionController extends Controller
{
    use FlashesCalculationErrors;

    protected const INERTIA_PREFIX = 'treasury/properties/exemptions';

    protected const ROUTE_PREFIX = 'office.treasury.properties.exemptions';

    public function __construct(
        protected PropertyTaxSettlementDocumentService $settlementService
    ) {}

    public function index(Request $request, ?Property $property = null): Response
    {
        if ($property) {
            $exemptions = $property->exemptions()
                ->with(['creator:id,name', 'assessments'])
                ->orderByDesc('created_at')
                ->paginate(15)
                ->withQueryString();

            return Inertia::render(static::INERTIA_PREFIX.'/Index', [
                'property' => $property,
                'exemptions' => $exemptions,
            ]);
        }

        $exemptions = Exemption::query()
            ->search($request->string('search')->toString())
            ->with(['property.owners', 'property.records', 'creator:id,name', 'assessments'])
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('treasury/exemptions/Index', [
            'exemptions' => $exemptions,
            'search' => $request->string('search')->toString(),
        ]);
    }

    public function create(Request $request, Property $property): Response
    {
        try {
            $outstandingYears = $this->settlementService->outstandingYears($property, chosen: PreviewedYears::from($request));
            $calculationError = null;
        } catch (PropertyTaxCalculationException $e) {
            $outstandingYears = [];
            $calculationError = $e->getMessage();
        }

        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'property' => $property,
            'kinds' => collect(ExemptionKind::cases())->map(fn (ExemptionKind $kind): array => [
                'value' => $kind->value,
                'label' => $kind->label(),
            ])->all(),
            'outstandingYears' => $outstandingYears,
            'calculationError' => $calculationError,
        ]);
    }

    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'kind' => ['required', Rule::enum(ExemptionKind::class)],
            'years' => 'required|array|min:1',
            'years.*' => 'integer',
            'document' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        try {
            $exemption = $this->settlementService->createExemption(
                $property,
                ExemptionKind::from($validated['kind']),
                $validated['years'],
                $request->file('document'),
            );
        } catch (PropertyTaxCalculationException $e) {
            return $this->backWithCalculationError($e);
        }

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $exemption]);
    }

    public function show(Property $property, Exemption $exemption): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'yearRows' => AssessmentLiquidationTable::summaryRows($exemption->printedYearAmounts()),
            'exemption' => $exemption->load(['creator:id,name', 'assessments' => fn ($query) => $query->orderBy('fiscal_year')]),
        ]);
    }

    public function download(Property $property, Exemption $exemption, Request $request): HttpResponse
    {
        $latestRecord = $property->latest_record;
        $mainOwner = $property->owners()->mainAsOf(! empty($exemption->years) ? max($exemption->years) : LocalDate::at()->year)->first();

        return Pdf::view('pdf.treasury.property-tax.Exemption', [
            'property' => $property,
            'exemption' => $exemption->load(['creator', 'assessments' => fn ($query) => $query->orderBy('fiscal_year')]),
            'latest_record' => $latestRecord,
            'main_owner' => $mainOwner,
        ])
            ->driver('dompdf')
            ->name("{$exemption->kind->value}-{$exemption->consecutive}.pdf")
            ->toResponse($request);
    }

    public function downloadDocument(Property $property, Exemption $exemption): StreamedResponse
    {
        abort_if($exemption->document_path === null, 404);

        return Storage::download($exemption->document_path, $exemption->document_filename);
    }

    public function annul(Property $property, Exemption $exemption): RedirectResponse
    {
        $this->settlementService->annul($exemption);

        return back();
    }

    public function restore(Property $property, Exemption $exemption): RedirectResponse
    {
        try {
            $this->settlementService->restore($exemption);
        } catch (PropertyTaxCalculationException $e) {
            return $this->backWithCalculationError($e);
        }

        return back();
    }
}
