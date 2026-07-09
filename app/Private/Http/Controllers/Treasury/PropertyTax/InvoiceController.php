<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Exceptions\Treasury\PropertyTaxPendingInvoiceOverlapException;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;

class InvoiceController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/properties/invoices';

    protected const ROUTE_PREFIX = 'private.treasury.properties.invoices';

    public function __construct(
        protected PropertyTaxDocumentGenerationService $documentService
    ) {}

    public function index(?Property $property = null): Response
    {
        if ($property) {
            $invoices = $property->invoices()
                ->withTrashed()
                ->orderByDesc('created_at')
                ->paginate(15)
                ->withQueryString();

            return Inertia::render(static::INERTIA_PREFIX.'/Index', [
                'property' => $property,
                'invoices' => $invoices,
            ]);
        }

        $invoices = Invoice::query()
            ->with('property')
            ->withTrashed()
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('treasury/invoices/Index', [
            'invoices' => $invoices,
        ]);
    }

    public function create(Property $property): Response|RedirectResponse
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', ['property' => $property]);
    }

    public function store(Request $request, Property $property): RedirectResponse
    {
        try {
            $invoice = $this->documentService->generateAndPersistInvoiceForProperty($property);
        } catch (PropertyTaxPendingInvoiceOverlapException) {
            return back()->withErrors(['error' => 'Ya existe una factura pendiente de pago que incluye una o más de las vigencias del predio. Anúlela o espere su vencimiento antes de generar una nueva.']);
        } catch (PropertyTaxCalculationException $e) {
            return back()->withErrors(['error' => 'No se pudo generar la factura. Verifique que la configuración tributaria esté completa. ('.$e->getMessage().')']);
        }

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $invoice]);
    }

    public function show(Property $property, Invoice $invoice): Response
    {
        $invoice->load('assessments.details');

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'invoice' => $invoice,
        ]);
    }

    public function download(Property $property, Invoice $invoice, Request $request): HttpResponse
    {
        $invoice->load('assessments.details.rate', 'assessments.record');
        $latestRecord = $property->records()->latest()->first();
        $mainOwner = $property->owners()->main()->latest()->first();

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

    public function trashedToggle(Property $property, Invoice $invoice): RedirectResponse
    {
        if ($invoice->trashed()) {
            $invoice->restore();
        } else {
            $invoice->delete();
        }

        return back();
    }

    public function destroy(Property $property, Invoice $invoice): RedirectResponse
    {
        $invoice->forceDelete();

        return redirect()->route(static::ROUTE_PREFIX.'.index', $property);
    }
}
