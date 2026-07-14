<?php

namespace App\Private\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountStatementController extends Controller
{
    /**
     * financiero identifies account statements by their `consecutive` (its
     * own legacy int id is defined to always match it), not the AMS ULID.
     */
    public function show(Request $request, int $consecutive): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $accountStatement = AccountStatement::where('consecutive', $consecutive)->firstOrFail();

        return response()->json($accountStatement->load('assessments'));
    }
}
