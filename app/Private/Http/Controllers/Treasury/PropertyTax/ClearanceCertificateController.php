<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Private\Services\Financiero\Treasury\FinancieroCashReceipt;
use App\Private\Services\Financiero\Treasury\FinancieroTreasuryParameters;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;
use Throwable;

class ClearanceCertificateController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/properties/clearance-certificates';

    protected const ROUTE_PREFIX = 'private.treasury.properties.clearance_certificates';

    public function __construct(
        protected PropertyTaxDocumentGenerationService $documentService,
        protected FinancieroCashReceipt $cashReceipts,
    ) {}

    public function index(Request $request, ?Property $property = null): Response
    {
        if ($property) {
            $certificates = $property->clearanceCertificates()
                ->withTrashed()
                ->orderByDesc('created_at')
                ->paginate(15)
                ->withQueryString();

            return Inertia::render(static::INERTIA_PREFIX.'/Index', [
                'property' => $property,
                'clearanceCertificates' => $certificates,
            ]);
        }

        $certificates = ClearanceCertificate::query()
            ->search($request->string('search')->toString())
            ->with(['property.owners', 'property.records'])
            ->withTrashed()
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('treasury/clearance-certificates/Index', [
            'clearanceCertificates' => $certificates,
            'search' => $request->string('search')->toString(),
        ]);
    }

    public function create(Property $property): Response|RedirectResponse
    {
        try {
            $debt = $this->documentService->outstandingDebtForProperty($property);
        } catch (PropertyTaxCalculationException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'property' => $property,
            'has_current_vigencia' => $this->documentService->hasRecordForCurrentVigencia($property),
            'has_debt' => $debt->isPositive(),
            'debt_total' => MoneyFactory::toDecimalString($debt),
        ]);
    }

    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'purpose' => 'nullable|string|max:255',
            'cash_receipt_number' => [
                'nullable',
                'digits_between:1,50',
                Rule::unique('property_tax_clearance_certificates', 'cash_receipt_number')->whereNull('deleted_at'),
            ],
        ], [
            'cash_receipt_number.unique' => __('exceptions.private.treasury.property_tax.cash_receipt_already_used'),
        ]);

        if (filled($validated['cash_receipt_number'] ?? null)) {
            try {
                $isValidReceipt = $this->cashReceipts->isValid($validated['cash_receipt_number']);
            } catch (Throwable $e) {
                report($e);

                return back()->withErrors(['cash_receipt_number' => __('exceptions.private.treasury.property_tax.cash_receipt_unverifiable')]);
            }

            if (! $isValidReceipt) {
                return back()->withErrors(['cash_receipt_number' => __('exceptions.private.treasury.property_tax.cash_receipt_invalid')]);
            }
        }

        try {
            $certificate = $this->documentService->createClearanceCertificateForProperty(
                $property,
                $validated,
            );
        } catch (PropertyTaxCalculationException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $certificate]);
    }

    public function show(Property $property, ClearanceCertificate $clearanceCertificate): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'clearanceCertificate' => $clearanceCertificate,
        ]);
    }

    public function download(Property $property, ClearanceCertificate $clearanceCertificate, Request $request, FinancieroTreasuryParameters $treasuryParameters): HttpResponse
    {
        $latestRecord = $property->latest_record;
        $mainOwner = $property->owners()->mainAsOf(($clearanceCertificate->created_at ?? now())->year)->first();
        $owners = $this->documentService->activeOwnersForProperty($property);
        $signer = $treasuryParameters->get();

        return Pdf::view('pdf.treasury.property-tax.ClearanceCertificate', [
            'property' => $property,
            'clearanceCertificate' => $clearanceCertificate,
            'latest_record' => $latestRecord,
            'main_owner' => $mainOwner,
            'owners' => $owners,
            'processed_by_name' => $clearanceCertificate->creator?->name,
            'signer_name' => $signer['clearance_certificate_signer_name'] ?? null,
            'signer_title' => $signer['clearance_certificate_signer_title'] ?? null,
        ])
            ->driver('dompdf')
            ->name("paz-y-salvo-{$clearanceCertificate->consecutive}.pdf")
            ->toResponse($request);
    }

    public function trashedToggle(Property $property, ClearanceCertificate $clearanceCertificate): RedirectResponse
    {
        if ($clearanceCertificate->trashed()) {
            $clearanceCertificate->restore();
        } else {
            $clearanceCertificate->delete();
        }

        return back();
    }
}
