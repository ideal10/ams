<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Exceptions\Treasury\DocumentAnnulmentException;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Exceptions\Treasury\PropertyTaxPendingInvoiceOverlapException;
use App\Office\Helpers\Treasury\AssessmentLiquidationTable;
use App\Office\Http\Controllers\Treasury\PropertyTax\Concerns\FlashesCalculationErrors;
use App\Office\Http\Controllers\Treasury\PropertyTax\Concerns\HasPropertyTaxLookups;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Treasury\PropertyTaxBarcodeService;
use App\Office\Services\Treasury\PropertyTaxCalculationService;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\Treasury\PropertyTax\PreviewedYears;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;

class InvoiceController extends Controller
{
    use FlashesCalculationErrors, HasPropertyTaxLookups;

    protected const INERTIA_PREFIX = 'treasury/properties/invoices';

    protected const ROUTE_PREFIX = 'office.treasury.properties.invoices';

    public function __construct(
        protected PropertyTaxCalculationService $taxService,
        protected PropertyTaxDocumentGenerationService $documentService,
        protected PropertyTaxBarcodeService $barcodeService,
    ) {}

    public function index(Request $request, ?Property $property = null): Response
    {
        if ($property) {
            $invoices = $property->invoices()
                ->orderByDesc('created_at')
                ->paginate(15)
                ->withQueryString();

            return Inertia::render(static::INERTIA_PREFIX.'/Index', [
                'property' => $property,
                'invoices' => $invoices,
            ]);
        }

        $invoices = Invoice::query()
            ->search($request->string('search')->toString())
            ->with(['property.owners', 'property.records'])
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('treasury/invoices/Index', [
            'invoices' => $invoices,
            'search' => $request->string('search')->toString(),
        ]);
    }

    public function create(Request $request, Property $property): Response|RedirectResponse
    {
        try {
            $assessments = collect($this->taxService->calculate($property));
            $preview = $this->documentService->preview($assessments->all(), PreviewedYears::from($request, $assessments->pluck('fiscal_year')->all()));
        } catch (PropertyTaxCalculationException $e) {
            return $this->backWithCalculationError($e);
        }
        $filter_record_year = $request->query('record_year');

        // Property Information

        $records = $property->records()
            ->with('economic_destination')
            ->latest()
            ->when($filter_record_year, fn ($q) => $q->inYear($filter_record_year))
            ->paginate(5, pageName: 'records')
            ->withQueryString();

        $filter_owner_year = $request->query('owner_year');
        $filter_owner_order = $request->query('owner_order');
        $filter_owner_name = $request->query('owner_name');
        $filter_owner_document = $request->query('owner_document');

        $owners = $property->owners()
            ->newestFirst()
            ->when($filter_owner_year, fn ($q) => $q->inYear($filter_owner_year))
            ->when($filter_owner_order, fn ($q) => $q->where('order', $filter_owner_order))
            ->when($filter_owner_name, fn ($q) => $q->where('name', 'like', "%{$filter_owner_name}%"))
            ->when($filter_owner_document, fn ($q) => $q->where('document_number', 'like', "%{$filter_owner_document}%"))
            ->paginate(5, pageName: 'owners')
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'property' => $property,
            'records' => $records,
            'owners' => $owners,
            'assessments' => $assessments->sortByDesc('fiscal_year')->values(),
            'preview' => $preview,
            'assessment_date' => now(),
            'lookups' => $this->propertyTaxLookups(),
        ]);
    }

    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'years' => 'required|array|min:1',
            'years.*' => 'integer|min:2000|max:2100',
        ]);

        try {
            $invoice = $this->documentService->generateAndPersistInvoiceForProperty(
                property: $property,
                filter_years: array_map('intval', $validated['years']),
            );
        } catch (PropertyTaxPendingInvoiceOverlapException $e) {
            return back()->with('office.error', $e->getMessage());
        } catch (PropertyTaxCalculationException $e) {
            return $this->backWithCalculationError($e);
        }

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $invoice]);
    }

    public function show(Property $property, Invoice $invoice): Response
    {
        $invoice->load('assessments.details', 'assessments.record');

        $latestOwnerYear = $property->owners()->max('fiscal_year');

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'owners' => $latestOwnerYear === null
                ? []
                : $property->owners()->where('fiscal_year', $latestOwnerYear)->orderBy('order')->get(),
            'invoice' => $invoice,
            'yearRows' => AssessmentLiquidationTable::summaryRows($invoice->printedYearAmounts()),
            'lookups' => $this->propertyTaxLookups(),
        ]);
    }

    public function download(Property $property, Invoice $invoice, Request $request): HttpResponse
    {
        $invoice->load('assessments.details.conceptRate.concept', 'assessments.record');

        if (! $invoice->barcode_string || ! $invoice->barcode_bytes) {
            $barcode = $this->barcodeService->generate(
                $invoice->consecutive,
                $invoice->amount,
                $invoice->due_date,
            );

            if ($barcode !== null) {
                $invoice->forceFill([
                    'barcode_string' => $barcode['human'],
                    'barcode_bytes' => $barcode['raw'],
                ])->save();
            }
        }

        $latestRecord = $property->latest_record;
        $mainOwner = $property->owners()->mainAsOf(max($invoice->years))->first();

        return Pdf::view('pdf.treasury.property-tax.Invoice', [
            'property' => $property,
            'invoice' => $invoice,
            'latest_record' => $latestRecord,
            'main_owner' => $mainOwner,
        ])
            ->driver('dompdf')
            ->name("factura-predial-{$invoice->consecutive}.pdf")
            ->toResponse($request);
    }

    public function annul(Property $property, Invoice $invoice): RedirectResponse
    {
        try {
            $invoice->annul();
        } catch (DocumentAnnulmentException $e) {
            return back()->with('office.error', $e->getMessage());
        }

        return back();
    }

    public function restore(Property $property, Invoice $invoice): RedirectResponse
    {
        $invoice->reinstate();

        return back();
    }

    /**
     * Annuls it: a deleted invoice would free its number for another one, while
     * Financiero, barcodes and the gateway still know it by that number.
     */
    public function destroy(Property $property, Invoice $invoice): RedirectResponse
    {
        try {
            $invoice->annul();
        } catch (DocumentAnnulmentException $e) {
            return back()->with('office.error', $e->getMessage());
        }

        return redirect()->route(static::ROUTE_PREFIX.'.index', $property);
    }
}
