<?php

namespace App\Organization\Http\Controllers\Treasury\Property;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Barryvdh\DomPDF\Facade\Pdf;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\Property;
use App\Organization\Models\Treasury\PropertyTaxAccountStatement;
use App\Organization\Services\Treasury\PropertyTaxAssessmentCalculator;
use App\Organization\Services\Treasury\PropertyTaxAssessmentCalculatorSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;

class PropertyTaxAccountStatementController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/properties/account-statements';
    protected const ROUTE_PREFIX = 'org.treasury.properties.account_statements';

    public function index(Property $property): Response
    {
        $account_statements = PropertyTaxAccountStatement::query()->withTrashed()
            ->orderByDesc('valid_before')
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'property' => $property,
            'account_statements' => $account_statements,
        ]);
    }

    public function create(Request $request, Property $property): Response
    {
        $assessments = [];

        $records = $property->records()
            ->orderByDesc('fiscal_year')
            ->get();

        foreach ($records as $record) {
            $settings = new PropertyTaxAssessmentCalculatorSettings($record,
                true, // interest enabled
                true, // incentive discount enabled
                true, // interest discount enabled
                now()->setMonth(2), // current date
                now()->setMonth(2) // current date
            );
            //$calculator = new PropertyTaxAssessmentCalculator($settings);
            $calculator = PropertyTaxAssessmentCalculator::fromRecord($record);
            $calculator->initialize();
            $calculator->calculate();
            $assessments[] = $calculator->getResult();
        }

        $assessments = collect($assessments);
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
            ->when($filter_record_year, fn($q) => $q->inYear($filter_record_year))
            ->paginate(5, pageName: 'records')
            ->withQueryString();

        $filter_owner_year = $request->query('owner_year');
        $filter_owner_order = $request->query('owner_order');
        $filter_owner_name = $request->query('owner_name');
        $filter_owner_document = $request->query('owner_document');

        $owners = $property->owners()
            ->latest()
            ->orderByDesc('order')
            ->when($filter_owner_year, fn($q) => $q->inYear($filter_owner_year))
            ->when($filter_owner_order, fn($q) => $q->where('order', $filter_owner_order))
            ->when($filter_owner_name, fn($q) => $q->where('name', 'like', "%{$filter_owner_name}%"))
            ->when($filter_owner_document, fn($q) => $q->where('document_number', 'like', "%{$filter_owner_document}%"))
            ->paginate(5, pageName: 'owners')
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX . '/Create', [
            'property' => $property,
            'records' => $records,
            'owners' => $owners,
            'assessments' => $assessment_paginator,
            'assessment_date' => now()
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'property_id' => 'required|exists:properties,id',
            'assessments' => 'required|array',
        ]);

        $account_statement = PropertyTaxAccountStatement::create($validated);

        return redirect()->route(static::ROUTE_PREFIX.'.show', $account_statement);
    }

    public function show(PropertyTaxAccountStatement $account_statement)
    {

    }
}
