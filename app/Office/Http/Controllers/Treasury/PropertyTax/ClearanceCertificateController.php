<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Http\Controllers\Treasury\PropertyTax\Concerns\FlashesCalculationErrors;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Office\Services\Financiero\Treasury\FinancieroCashReceipt;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\Money\MoneyFactory;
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
    use FlashesCalculationErrors;

    protected const INERTIA_PREFIX = 'treasury/properties/clearance-certificates';

    protected const ROUTE_PREFIX = 'office.treasury.properties.clearance_certificates';

    public function __construct(
        protected PropertyTaxDocumentGenerationService $documentService,
        protected FinancieroCashReceipt $cashReceipts,
    ) {}

    public function index(Request $request, ?Property $property = null): Response
    {
        if ($property) {
            $certificates = $property->clearanceCertificates()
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
            return $this->backWithCalculationError($e);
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
                Rule::unique('property_tax_clearance_certificates', 'cash_receipt_number')->whereNull('annulled_at'),
            ],
        ], [
            'cash_receipt_number.unique' => __('exceptions.office.treasury.property_tax.cash_receipt_already_used'),
        ]);

        if (filled($validated['cash_receipt_number'] ?? null)) {
            try {
                $isValidReceipt = $this->cashReceipts->isValid($validated['cash_receipt_number']);
            } catch (Throwable $e) {
                report($e);

                return back()->withErrors(['cash_receipt_number' => __('exceptions.office.treasury.property_tax.cash_receipt_unverifiable')]);
            }

            if (! $isValidReceipt) {
                return back()->withErrors(['cash_receipt_number' => __('exceptions.office.treasury.property_tax.cash_receipt_invalid')]);
            }
        }

        try {
            $certificate = $this->documentService->createClearanceCertificateForProperty(
                $property,
                $validated,
            );
        } catch (PropertyTaxCalculationException $e) {
            return $this->backWithCalculationError($e);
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

    public function download(Property $property, ClearanceCertificate $clearanceCertificate, Request $request): HttpResponse
    {
        return Pdf::view('pdf.treasury.property-tax.ClearanceCertificate', $this->documentService->clearanceCertificatePdfData($property, $clearanceCertificate))
            ->driver('dompdf')
            ->name("paz-y-salvo-{$clearanceCertificate->consecutive}.pdf")
            ->toResponse($request);
    }

    public function annul(Property $property, ClearanceCertificate $clearanceCertificate): RedirectResponse
    {
        $clearanceCertificate->annul();

        return back();
    }

    public function restore(Property $property, ClearanceCertificate $clearanceCertificate): RedirectResponse
    {
        $clearanceCertificate->reinstate();

        return back();
    }
}
