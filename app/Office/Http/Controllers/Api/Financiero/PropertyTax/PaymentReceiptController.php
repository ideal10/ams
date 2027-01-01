<?php

namespace App\Office\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Services\Financiero\Bridge\Contract;
use App\Office\Services\Financiero\Bridge\Inbound\CashReceipts;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The cash receipts of property tax invoices. Financiero names an invoice by
 * its `consecutive` (its `idpredial` / `id_recaudo`), not by the AMS ULID.
 */
class PaymentReceiptController extends Controller
{
    public function __construct(private CashReceipts $receipts) {}

    /**
     * A Financiero from before the contract sends the amount and, if it wants,
     * its own receipt number and how the money splits over fiscal years and
     * concepts (`allocation`), which the ledger then keeps.
     */
    public function store(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        if (Contract::isSpokenBy($request)) {
            return $this->receipts->record($request)->toResponse();
        }

        $validated = $request->validate([
            'invoice_consecutive' => 'required_without:authorized_invoice_consecutive|nullable|integer|exists:property_tax_invoices,consecutive',
            'authorized_invoice_consecutive' => 'required_without:invoice_consecutive|nullable|integer|exists:property_tax_authorized_invoices,consecutive',
            'amount' => 'required|numeric|min:0',
            'ip' => 'nullable|string',
            'financiero_receipt_number' => 'nullable|integer|min:1',
            'allocation' => 'nullable|array|min:1',
            'allocation.*.fiscal_year' => 'required|integer',
            'allocation.*.concept' => ['required', Rule::in(YearAmounts::ALLOCATABLE)],
            'allocation.*.amount' => 'required|numeric|min:0',
        ]);

        [$receipt, $isNew] = $this->receipts->recordFromOldRelease(
            isset($validated['authorized_invoice_consecutive']) ? InvoiceSeries::KIND_AUTHORIZED_INVOICE : InvoiceSeries::KIND_INVOICE,
            (int) ($validated['authorized_invoice_consecutive'] ?? $validated['invoice_consecutive']),
            $validated,
            $request->ip(),
        );

        return response()->json($receipt, $isNew ? 201 : 200);
    }

    public function reverse(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        return $this->receipts->reverse($request)->toResponse();
    }

    public function destroy(Request $request, int $consecutive): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        $paymentReceipt = PaymentReceipt::where('consecutive', $consecutive)->firstOrFail();
        $paymentReceipt->reverse();

        return response()->json($paymentReceipt);
    }

    /**
     * financiero's legacy annulment flow only knows which invoice was paid,
     * not which PaymentReceipt id settled it — reverse the invoice's most
     * recent still-active receipt instead of requiring the receipt id.
     */
    public function destroyForInvoice(Request $request, int $invoiceConsecutive): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        // Regular and authorized invoices share the consecutive series.
        $invoice = InvoiceSeries::findByConsecutive($invoiceConsecutive) ?? abort(404);

        $paymentReceipt = PaymentReceipt::where('payable_type', $invoice->getMorphClass())
            ->where('payable_id', $invoice->id)
            ->whereNull('reversed_at')
            ->latest()
            ->firstOrFail();

        $paymentReceipt->reverse();

        return response()->json($paymentReceipt);
    }
}
