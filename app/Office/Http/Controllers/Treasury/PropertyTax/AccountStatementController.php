<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Helpers\Treasury\AssessmentLiquidationTable;
use App\Office\Http\Controllers\Treasury\PropertyTax\Concerns\FlashesCalculationErrors;
use App\Office\Http\Controllers\Treasury\PropertyTax\Concerns\HasPropertyTaxLookups;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Services\Treasury\PropertyTaxCalculationService;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\Treasury\PropertyTax\PreviewedYears;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;

class AccountStatementController extends Controller
{
    use FlashesCalculationErrors, HasPropertyTaxLookups;

    protected const INERTIA_PREFIX = 'treasury/properties/account-statements';

    protected const ROUTE_PREFIX = 'office.treasury.properties.account_statements';

    public function __construct(
        protected PropertyTaxCalculationService $taxService,
        protected PropertyTaxDocumentGenerationService $documentService,
    ) {}

    public function index(Request $request, ?Property $property = null): Response
    {
        if ($property) {
            $account_statements = $property->accountStatements()
                ->with('assessments')
                ->withTrashed()
                ->orderByDesc('valid_before')
                ->paginate(15)
                ->withQueryString();

            return Inertia::render(static::INERTIA_PREFIX.'/Index', [
                'property' => $property,
                'account_statements' => $account_statements,
            ]);
        }

        $account_statements = AccountStatement::query()
            ->search($request->string('search')->toString())
            ->with(['property.owners', 'property.records', 'assessments'])
            ->withTrashed()
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('treasury/account-statements/Index', [
            'account_statements' => $account_statements,
            'search' => $request->string('search')->toString(),
        ]);
    }

    public function create(Request $request, Property $property): Response|RedirectResponse
    {
        try {
            $assessments = collect($this->taxService->calculate($property));
            $preview = $this->documentService->preview($assessments->all(), PreviewedYears::from($request));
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
        try {
            $account_statement = $this->documentService->generateAndPersistAccountStatementForProperty($property);
        } catch (PropertyTaxCalculationException $e) {
            return $this->backWithCalculationError($e);
        }

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $account_statement]);
    }

    public function show(Property $property, AccountStatement $account_statement): Response
    {
        $account_statement->load('assessments.details', 'assessments.record');

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'account_statement' => $account_statement,
            'yearRows' => AssessmentLiquidationTable::summaryRows($account_statement->printedYearAmounts()),
            'lookups' => $this->propertyTaxLookups(),
        ]);
    }

    public function download(Property $property, AccountStatement $account_statement, Request $request): HttpResponse
    {
        $account_statement->load('assessments.details.conceptRate.concept', 'assessments.record');
        $latestRecord = $property->latest_record;
        $owners = $this->documentService->activeOwnersForProperty($property);

        return Pdf::view('pdf.treasury.property-tax.AccountStatement', [
            'property' => $property,
            'account_statement' => $account_statement,
            'latest_record' => $latestRecord,
            'owners' => $owners,
        ])
            ->driver('dompdf')
            ->name("estado-cuenta-{$account_statement->consecutive}.pdf")
            ->toResponse($request);
    }
}
