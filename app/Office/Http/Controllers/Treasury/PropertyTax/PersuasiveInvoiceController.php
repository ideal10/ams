<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Exceptions\Treasury\DocumentAnnulmentException;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Http\Controllers\Treasury\PropertyTax\Concerns\FlashesCalculationErrors;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\DocumentSetting;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Services\Treasury\PdfViewToWordExportService;
use App\Office\Services\Treasury\PropertyTaxCalculationService;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\LocalDate;
use App\Office\Support\Treasury\PropertyTax\PreviewedYears;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;

class PersuasiveInvoiceController extends Controller
{
    use FlashesCalculationErrors;

    protected const INERTIA_PREFIX = 'treasury/properties/persuasive-invoices';

    protected const ROUTE_PREFIX = 'office.treasury.properties.persuasive_invoices';

    public function __construct(
        protected PropertyTaxCalculationService $taxService,
        protected PropertyTaxDocumentGenerationService $documentService,
    ) {}

    public function index(Request $request, ?Property $property = null): Response
    {
        if ($property) {
            $persuasiveInvoices = $property->persuasiveInvoices()
                ->whereNull('persuasive_invoice_generation_id')
                ->orderByDesc('created_at')
                ->paginate(15)
                ->withQueryString();

            return Inertia::render(static::INERTIA_PREFIX.'/Index', [
                'property' => $property,
                'persuasiveInvoices' => $persuasiveInvoices,
                'manual_generation_enabled' => $this->manualGenerationEnabled(),
            ]);
        }

        $persuasiveInvoices = PersuasiveInvoice::query()
            ->search($request->string('search')->toString())
            ->whereNull('persuasive_invoice_generation_id')
            ->with(['property.owners', 'property.records'])
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('treasury/persuasive-invoices/Index', [
            'persuasiveInvoices' => $persuasiveInvoices,
            'search' => $request->string('search')->toString(),
            'manual_generation_enabled' => $this->manualGenerationEnabled(),
        ]);
    }

    public function create(Request $request, Property $property): Response
    {
        $assessments = $this->taxService->calculate($property);
        $invoicedYears = $this->documentService->activePersuasiveInvoiceYears($property);
        $notInvoiced = array_diff(array_column($assessments, 'fiscal_year'), array_keys($invoicedYears));

        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'property' => $property,
            'assessments' => $assessments,
            'invoiced_years' => (object) $invoicedYears,
            'preview' => $this->documentService->preview($assessments, PreviewedYears::from($request, $notInvoiced)),
        ]);
    }

    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'years' => 'required|array|min:1',
            'years.*' => 'integer|min:2000|max:2100',
            'notice_date' => 'nullable|date',
        ]);

        try {
            $persuasiveInvoice = $this->documentService->generatePersuasiveInvoiceForProperty(
                property: $property,
                filter_years: array_map('intval', $validated['years']),
                now: isset($validated['notice_date']) ? LocalDate::parse($validated['notice_date']) : null,
            );
        } catch (PropertyTaxCalculationException $e) {
            return $this->backWithCalculationError($e);
        }

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $persuasiveInvoice]);
    }

    public function show(Property $property, PersuasiveInvoice $persuasiveInvoice): Response
    {
        $persuasiveInvoice->load('assessments.details');

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'persuasiveInvoice' => $persuasiveInvoice,
        ]);
    }

    public function download(Property $property, PersuasiveInvoice $persuasiveInvoice, Request $request): HttpResponse
    {
        return Pdf::view('pdf.treasury.property-tax.PersuasiveInvoice', $this->viewData($property, $persuasiveInvoice))
            ->driver('dompdf')
            ->name("factura-persuasiva-{$persuasiveInvoice->consecutive}.pdf")
            ->toResponse($request);
    }

    public function word(Property $property, PersuasiveInvoice $persuasiveInvoice, PdfViewToWordExportService $wordExport): HttpResponse
    {
        return $wordExport->fromView(
            'pdf.treasury.property-tax.PersuasiveInvoice',
            $this->viewData($property, $persuasiveInvoice),
            "factura-persuasiva-{$persuasiveInvoice->consecutive}.docx",
        );
    }

    public function annul(Property $property, PersuasiveInvoice $persuasiveInvoice): RedirectResponse
    {
        try {
            $persuasiveInvoice->annul();
        } catch (DocumentAnnulmentException $e) {
            return back()->with('office.error', $e->getMessage());
        }

        return back();
    }

    public function restore(Property $property, PersuasiveInvoice $persuasiveInvoice): RedirectResponse
    {
        $persuasiveInvoice->reinstate();

        return back();
    }

    /**
     * Whether the tenant's document settings let staff generate persuasive
     * invoices one property at a time.
     */
    protected function manualGenerationEnabled(): bool
    {
        return DocumentSetting::current()->persuasiveInvoiceGenerationMode()->allowsManual();
    }

    /**
     * @return array<string, mixed>
     */
    protected function viewData(Property $property, PersuasiveInvoice $persuasiveInvoice): array
    {
        $persuasiveInvoice->load('assessments.details.conceptRate.concept', 'assessments.record', 'property', 'generation');

        return [
            'invoice' => $persuasiveInvoice,
            'property' => $property,
            'latest_record' => $property->latest_record,
            'main_owner' => $property->owners()->mainAsOf(max($persuasiveInvoice->years))->first(),
            'owners' => $property->owners()->newestFirst()->get(),
            'documentSettings' => DocumentSetting::current(),
        ];
    }
}
