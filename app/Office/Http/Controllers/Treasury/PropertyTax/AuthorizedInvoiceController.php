<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Exceptions\Treasury\DocumentAnnulmentException;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Http\Controllers\Treasury\PropertyTax\Concerns\FlashesCalculationErrors;
use App\Office\Jobs\Treasury\SyncPropertyTaxLiquidation;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;

class AuthorizedInvoiceController extends Controller
{
    use FlashesCalculationErrors;

    protected const INERTIA_PREFIX = 'treasury/properties/authorized-invoices';

    protected const ROUTE_PREFIX = 'office.treasury.properties.authorized_invoices';

    public function __construct(
        protected PropertyTaxDocumentGenerationService $documentService
    ) {}

    public function index(Request $request, ?Property $property = null): Response
    {
        if ($property) {
            $authorizedInvoices = $property->authorizedInvoices()
                ->orderByDesc('created_at')
                ->paginate(15)
                ->withQueryString();

            return Inertia::render(static::INERTIA_PREFIX.'/Index', [
                'property' => $property,
                'authorizedInvoices' => $authorizedInvoices,
            ]);
        }

        $authorizedInvoices = AuthorizedInvoice::query()
            ->search($request->string('search')->toString())
            ->with(['property.owners', 'property.records'])
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('treasury/authorized-invoices/Index', [
            'authorizedInvoices' => $authorizedInvoices,
            'search' => $request->string('search')->toString(),
        ]);
    }

    public function create(Property $property): Response
    {
        $accountStatements = $property->accountStatements()
            ->with('assessments.details')
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'property' => $property,
            'accountStatements' => $accountStatements,
        ]);
    }

    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'account_statement_id' => [
                'required',
                Rule::exists('property_tax_account_statements', 'id')->where('property_id', $property->id),
            ],
            'assessment_ids' => 'nullable|array',
            'assessment_ids.*' => 'string',
        ]);

        $accountStatement = AccountStatement::findOrFail($validated['account_statement_id']);

        try {
            $authorizedInvoice = $this->documentService->generateAuthorizedInvoiceFromAccountStatement(
                $accountStatement,
                $validated['assessment_ids'] ?? null,
            );
        } catch (PropertyTaxCalculationException $e) {
            return $this->backWithCalculationError($e);
        }

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $authorizedInvoice]);
    }

    public function show(Property $property, AuthorizedInvoice $authorizedInvoice): Response
    {
        $authorizedInvoice->load('assessments.details');

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'authorizedInvoice' => $authorizedInvoice,
        ]);
    }

    public function annul(Property $property, AuthorizedInvoice $authorizedInvoice): RedirectResponse
    {
        try {
            $authorizedInvoice->annul();
        } catch (DocumentAnnulmentException $e) {
            return back()->with('office.error', $e->getMessage());
        }

        SyncPropertyTaxLiquidation::dispatch($authorizedInvoice->consecutive)->afterCommit();

        return back();
    }

    public function restore(Property $property, AuthorizedInvoice $authorizedInvoice): RedirectResponse
    {
        $authorizedInvoice->reinstate();

        SyncPropertyTaxLiquidation::dispatch($authorizedInvoice->consecutive)->afterCommit();

        return back();
    }

    public function download(Property $property, AuthorizedInvoice $authorizedInvoice, Request $request): HttpResponse
    {
        $authorizedInvoice->load('assessments.details.conceptRate.concept');
        $latestRecord = $property->latest_record;
        $mainOwner = $property->owners()->mainAsOf(max($authorizedInvoice->years))->first();

        return Pdf::view('pdf.treasury.property-tax.AuthorizedInvoice', [
            'property' => $property,
            'authorizedInvoice' => $authorizedInvoice,
            'latest_record' => $latestRecord,
            'main_owner' => $mainOwner,
        ])
            ->driver('dompdf')
            ->name("factura-autorizada-{$authorizedInvoice->consecutive}.pdf")
            ->toResponse($request);
    }
}
