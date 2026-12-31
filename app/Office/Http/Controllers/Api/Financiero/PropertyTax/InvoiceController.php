<?php

namespace App\Office\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Exceptions\Treasury\DocumentAnnulmentException;
use App\Office\Jobs\Treasury\SyncPropertyTaxLiquidation;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    /**
     * financiero identifies invoices by their `consecutive` (its own legacy
     * `idpredial` is defined to always match it), not the AMS ULID. Regular
     * and authorized invoices share that series, so either can be annulled.
     */
    public function destroy(Request $request, int $consecutive): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        // Annulled ones too: financiero retries an annulment it did not see succeed, and the repeat must not 404.
        $invoice = InvoiceSeries::findByConsecutive($consecutive, withAnnulled: true) ?? abort(404);

        try {
            $invoice->annul();
        } catch (DocumentAnnulmentException $e) {
            abort(409, $e->getMessage());
        }

        SyncPropertyTaxLiquidation::dispatch($invoice->consecutive)->afterCommit();

        return response()->json(['annulled_at' => $invoice->annulled_at]);
    }
}
