<?php

namespace App\Counter\Http\Controllers\Page;

use App\Http\Controllers\Controller;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Models\Treasury\FiscalUnitRange;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Office\Models\Treasury\PropertyTax\EconomicDestination;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyType;
use App\Office\Services\Treasury\ElectronicPaymentService;
use App\Office\Services\Treasury\PropertyTaxCalculationService;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use App\Office\Support\Treasury\PropertyTax\PreviewedYears;
use App\Services\PiiRedactor;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;

class PropertyTaxController extends Controller
{
    protected const INERTIA_PREFIX = 'property-tax';

    public function __construct(
        protected PropertyTaxCalculationService $taxService,
        protected PiiRedactor $redactor,
        protected ElectronicPaymentService $paymentService,
        protected PropertyTaxDocumentGenerationService $documentService,
    ) {}

    public function index(Request $request): Response
    {
        $filter_search = $request->input('search');

        if (! (empty($filter_search) || $filter_search === '')) {
            $properties = Property::withTrashed()
                ->search($filter_search, includeOwners: false)
                ->paginate(10)->withQueryString();

            $this->redactor->startRedacting();
            $properties = $properties->through(function (Property $property) {
                $owner = $property->latest_main_owner;

                return [
                    'id' => $property->id,
                    'registration_number' => $property->registration_number,
                    'cadastral_code' => $property->cadastral_code,
                    'latest_record' => $property->latest_record,
                    'latest_main_owner' => $owner ? $this->redactor->redact($owner) : null,
                ];
            });
        } else {
            $properties = null;
        }

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['properties' => $properties]);
    }

    public function show(Request $request, Property $property): Response
    {
        $filter_record_year = $request->query('record_year');

        $records = $property->records()
            ->with('economic_destination')
            ->orderByDesc('fiscal_year')
            ->when($filter_record_year, fn ($q) => $q->inYear($filter_record_year))
            ->paginate(5, pageName: 'records')
            ->withQueryString();

        try {
            $assessmentsCollection = collect($this->taxService->calculate($property))
                ->sortByDesc('fiscal_year')
                ->values();
            $preview = $this->documentService->preview($assessmentsCollection->all(), PreviewedYears::from($request));
        } catch (PropertyTaxCalculationException) {
            // Counter never shows raw exception detail; always a generic message.
            session()->flash('counter.error', __('exceptions.generic.counter'));
            $assessmentsCollection = collect();
            $preview = null;
        }
        $assessments = $assessmentsCollection->values();

        $paymentServices = $this->paymentService->availableSettings()
            ->map(fn ($s) => ['type' => $s->type])
            ->values();

        // Regular and authorized invoices alike; `kind` picks the download route.
        $invoices = InvoiceSeries::allForProperty($property)
            ->map(fn (Invoice|AuthorizedInvoice $invoice) => $invoice
                ->setVisible(['id', 'consecutive', 'years', 'due_date', 'amount', 'created_at', 'kind'])
                ->toArray());

        $accountStatements = $property->accountStatements()
            ->orderByDesc('created_at')
            ->get(['id', 'consecutive', 'years', 'valid_before', 'created_at']);

        $clearanceCertificates = $property->clearanceCertificates()
            ->notAnnulled()
            ->orderByDesc('created_at')
            ->get(['id', 'consecutive', 'valid_until', 'created_at']);

        $this->redactor->startRedacting();
        $owner = $property->latest_main_owner;
        $propertyData = $property->makeHidden(['latest_main_owner'])->toArray();
        $propertyData['latest_main_owner'] = $owner ? $this->redactor->redact($owner)->toArray() : null;

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $propertyData,
            'records' => $records,
            'assessments' => $assessments,
            'preview' => $preview,
            'paymentServices' => $paymentServices,
            'invoices' => $invoices,
            'accountStatements' => $accountStatements,
            'clearanceCertificates' => $clearanceCertificates,
            'lookups' => [
                'propertyTypes' => PropertyType::orderBy('name')->get(['id', 'name', 'code']),
                'economicDestinations' => EconomicDestination::orderBy('name')->get(['id', 'name']),
                'fiscalUnitRanges' => FiscalUnitRange::orderBy('name')->get(['id', 'name']),
            ],
        ]);
    }

    public function downloadInvoice(Property $property, Invoice $invoice, Request $request): HttpResponse
    {
        abort_if($invoice->property_id !== $property->id || $invoice->isAnnulled(), 404);

        $invoice->load('assessments.details.conceptRate.concept', 'assessments.record', 'property');

        return Pdf::view('pdf.treasury.property-tax.Invoice', [
            'property' => $property,
            'invoice' => $invoice,
        ])
            ->driver('dompdf')
            ->name("factura-predial-{$invoice->consecutive}.pdf")
            ->toResponse($request);
    }

    public function downloadAuthorizedInvoice(Property $property, AuthorizedInvoice $authorizedInvoice, Request $request): HttpResponse
    {
        abort_if($authorizedInvoice->property_id !== $property->id || $authorizedInvoice->isAnnulled(), 404);

        $authorizedInvoice->load('assessments.details.conceptRate.concept');

        return Pdf::view('pdf.treasury.property-tax.AuthorizedInvoice', [
            'property' => $property,
            'authorizedInvoice' => $authorizedInvoice,
            'latest_record' => $property->latest_record,
            'main_owner' => $property->owners()->mainAsOf(max($authorizedInvoice->years))->first(),
        ])
            ->driver('dompdf')
            ->name("factura-predial-{$authorizedInvoice->consecutive}.pdf")
            ->toResponse($request);
    }

    public function downloadAccountStatement(Property $property, AccountStatement $account_statement, Request $request): HttpResponse
    {
        abort_if($account_statement->property_id !== $property->id, 404);

        $account_statement->load('assessments.details.conceptRate.concept', 'assessments.record', 'property');

        return Pdf::view('pdf.treasury.property-tax.AccountStatement', [
            'property' => $property,
            'account_statement' => $account_statement,
            'owners' => $this->documentService->activeOwnersForProperty($property),
        ])
            ->driver('dompdf')
            ->name("estado-cuenta-{$account_statement->consecutive}.pdf")
            ->toResponse($request);
    }

    /**
     * Annulled certificates are not served.
     */
    public function downloadClearanceCertificate(Property $property, ClearanceCertificate $clearance_certificate, Request $request): HttpResponse
    {
        abort_if($clearance_certificate->property_id !== $property->id || $clearance_certificate->isAnnulled(), 404);

        return Pdf::view(
            'pdf.treasury.property-tax.ClearanceCertificate',
            $this->documentService->clearanceCertificatePdfData($property, $clearance_certificate),
        )
            ->driver('dompdf')
            ->name("paz-y-salvo-{$clearance_certificate->consecutive}.pdf")
            ->toResponse($request);
    }
}
