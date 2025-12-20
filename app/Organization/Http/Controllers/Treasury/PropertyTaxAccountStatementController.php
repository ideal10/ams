<?php

namespace App\Organization\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\PropertyTaxAccountStatement;

class PropertyTaxAccountStatementController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/property-tax-account-statements';
    protected const ROUTE_PREFIX = 'org.treasury.account_statements';

    public function index(): Response
    {
        //$account_statements = PropertyTaxAccountStatement::query()->withTrashed()
        //    ->orderByDesc('valid_before')
        //    ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            //'account_statements' => $account_statements,
        ]);
    }
}
