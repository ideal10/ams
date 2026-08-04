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

        // FIXME: unlike index() below, this doesn't eager-load
        // `assessments.details`. financiero's PredialAutorizadoController
        // (create-authorized-invoice screen) needs each AssessmentDetail
        // (predial/bomberil/ambiental/alumbrado, with rate caps and per-type
        // interest/discount already applied) to rebuild its `liquidacion.
        // vigencias` breakdown, and currently can't do so safely without it
        // — see financiero's PredialAutorizadoController::getData().
        return response()->json($accountStatement->load('assessments'));
    }

    /**
     * Account statements not yet turned into an `AuthorizedInvoice` or
     * `Agreement` — replaces legacy `selectEstadosCuentas()`/
     * `filterCuentasRecientes()`, which listed statements still available to
     * be picked up for one of those two exceptional flows.
     */
    public function index(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'unconverted' => 'nullable|boolean',
            'created_today' => 'nullable|boolean',
        ]);

        $query = AccountStatement::query();

        if ($validated['unconverted'] ?? false) {
            $query->whereDoesntHave('authorizedInvoices')->whereDoesntHave('agreements');
        }

        if ($validated['created_today'] ?? false) {
            $query->whereDate('created_at', now()->toDateString());
        }

        return response()->json($query->with(['property', 'assessments.details'])->latest()->get());
    }
}
