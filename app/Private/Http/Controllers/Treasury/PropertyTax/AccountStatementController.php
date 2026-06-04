<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use Inertia\Inertia;
use Inertia\Response;

class PropertyAccountStatementController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/account-statements';

    protected const ROUTE_PREFIX = 'org.treasury.account_statements';

    public function index(): Response
    {
        $account_statements = AccountStatement::query()->withTrashed()
            ->orderByDesc('valid_before')
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'account_statements' => $account_statements,
        ]);
    }

    public function show(AccountStatement $account_statement) {}
}
