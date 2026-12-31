<?php

namespace App\Office\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use Illuminate\Database\Eloquent\Builder;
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

        $accountStatement->setAttribute('year_amounts', $accountStatement->printedYearAmounts())->makeVisible('year_amounts');

        // The property, its owners and each year's record let financiero's legacy
        // "predial autorizado" screen build its per-year breakdown without a second call.
        return response()->json($accountStatement->load([
            'property.owners' => fn ($query) => $query->orderByDesc('fiscal_year')->orderByDesc('is_main'),
            'assessments.details',
            'assessments.record.property_type',
            'assessments.record.economic_destination',
        ]));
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
            $query->whereDoesntHave('authorizedInvoices', fn (Builder $invoices) => $invoices->notAnnulled())->whereDoesntHave('agreements');
        }

        if ($validated['created_today'] ?? false) {
            $query->whereDate('created_at', now()->toDateString());
        }

        return response()->json(
            $query->with(['property', 'assessments.details', 'assessments.record'])->latest()->get()->each(
                fn (AccountStatement $statement) => $statement->setAttribute('year_amounts', $statement->printedYearAmounts())->makeVisible('year_amounts'),
            ),
        );
    }
}
