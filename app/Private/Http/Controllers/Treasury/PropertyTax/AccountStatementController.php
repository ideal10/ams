<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Http\Controllers\Treasury\PropertyTax\Concerns\HasPropertyTaxLookups;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Services\Treasury\PropertyTaxCalculationService;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;

class AccountStatementController extends Controller
{
    use HasPropertyTaxLookups;

    protected const INERTIA_PREFIX = 'treasury/properties/account-statements';

    protected const ROUTE_PREFIX = 'private.treasury.properties.account_statements';

    public function __construct(
        protected PropertyTaxCalculationService $taxService,
        protected PropertyTaxDocumentGenerationService $documentService,
    ) {}

    public function index(?Property $property = null): Response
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
            ->with(['property.owners', 'property.records', 'assessments'])
            ->withTrashed()
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('treasury/account-statements/Index', [
            'account_statements' => $account_statements,
        ]);
    }

    public function create(Request $request, Property $property): Response|RedirectResponse
    {
        try {
            $assessments = collect($this->taxService->calculate($property));
        } catch (PropertyTaxCalculationException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
        $page = LengthAwarePaginator::resolveCurrentPage('page');

        $assessment_paginator = new LengthAwarePaginator(
            array_values($assessments->forPage($page, 10)->toArray()),
            $assessments->count(),
            10,
            $page,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => $request->query(),
            ]
        );

        $filter_record_year = $request->query('record_year');

        // Property Information

        $records = $property->records()
            ->latest()
            ->when($filter_record_year, fn ($q) => $q->inYear($filter_record_year))
            ->paginate(5, pageName: 'records')
            ->withQueryString();

        $filter_owner_year = $request->query('owner_year');
        $filter_owner_order = $request->query('owner_order');
        $filter_owner_name = $request->query('owner_name');
        $filter_owner_document = $request->query('owner_document');

        $owners = $property->owners()
            ->latest()
            ->orderByDesc('order')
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
            'assessments' => $assessment_paginator,
            'assessment_date' => now(),
            'lookups' => $this->propertyTaxLookups(),
        ]);
    }

    public function store(Request $request, Property $property): RedirectResponse
    {
        try {
            $account_statement = $this->documentService->generateAndPersistAccountStatementForProperty($property);
        } catch (PropertyTaxCalculationException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $account_statement]);
    }

    public function show(Property $property, AccountStatement $account_statement): Response
    {
        $account_statement->load('assessments.details');

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'account_statement' => $account_statement,
            'lookups' => $this->propertyTaxLookups(),
        ]);
    }

    public function download(Property $property, AccountStatement $account_statement, Request $request): HttpResponse
    {
        $account_statement->load('assessments.details.conceptRate.concept', 'assessments.record');
        $latestRecord = $property->records()->latest()->first();
        $mainOwner = $property->owners()->main()->latest()->first();

        return Pdf::view('pdf.treasury.property-tax.AccountStatement', [
            'property' => $property,
            'account_statement' => $account_statement,
            'latest_record' => $latestRecord,
            'main_owner' => $mainOwner,
        ])
            ->driver('dompdf')
            ->name("estado-cuenta-{$account_statement->consecutive}.pdf")
            ->toResponse($request);
    }
}
