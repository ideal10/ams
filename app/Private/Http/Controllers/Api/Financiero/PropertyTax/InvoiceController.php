<?php

namespace App\Private\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Jobs\Treasury\SyncPropertyTaxLiquidation;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    /**
     * financiero identifies invoices by their `consecutive` (its own legacy
     * `idpredial` is defined to always match it), not the AMS ULID.
     */
    public function destroy(Request $request, int $consecutive): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        // withTrashed: financiero retries an annulment it did not see succeed, and the repeat must not 404.
        $invoice = Invoice::withTrashed()->where('consecutive', $consecutive)->firstOrFail();

        if (! $invoice->trashed()) {
            $invoice->delete();
        }

        SyncPropertyTaxLiquidation::dispatch($invoice->consecutive)->afterCommit();

        return response()->json(['deleted_at' => $invoice->deleted_at]);
    }
}
