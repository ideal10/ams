<?php

namespace App\Organization\Http\Controllers\Treasury;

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
    protected const INERTIA_PREFIX = 'treasury/account-statements';
    protected const ROUTE_PREFIX = 'org.treasury.account_statements';

    public function index(): Response
    {
        $account_statements = PropertyTaxAccountStatement::query()->withTrashed()
            ->orderByDesc('valid_before')
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'account_statements' => $account_statements,
        ]);
    }
    public function show(PropertyTaxAccountStatement $account_statement)
    {

    }
}
