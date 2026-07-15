<?php

namespace App\Private\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\PaymentReceipt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentReceiptController extends Controller
{
    /**
     * financiero identifies invoices/authorized invoices/payment receipts by
     * their `consecutive` (its own legacy int ids are defined to always
     * match it), not the AMS ULID.
     */
    public function store(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        $validated = $request->validate([
            'invoice_consecutive' => 'required_without:authorized_invoice_consecutive|nullable|integer|exists:property_tax_invoices,consecutive',
            'authorized_invoice_consecutive' => 'required_without:invoice_consecutive|nullable|integer|exists:property_tax_authorized_invoices,consecutive',
            'amount' => 'required|numeric|min:0',
            'ip' => 'nullable|string',
        ]);

        $payable = isset($validated['authorized_invoice_consecutive'])
            ? AuthorizedInvoice::where('consecutive', $validated['authorized_invoice_consecutive'])->firstOrFail()
            : Invoice::where('consecutive', $validated['invoice_consecutive'])->firstOrFail();

        $receipt = PaymentReceipt::record($payable, $validated['amount'], $validated['ip'] ?? $request->ip());

        return response()->json($receipt, 201);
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

        $invoice = Invoice::where('consecutive', $invoiceConsecutive)->firstOrFail();

        $paymentReceipt = PaymentReceipt::where('payable_type', $invoice->getMorphClass())
            ->where('payable_id', $invoice->id)
            ->whereNull('reversed_at')
            ->latest()
            ->firstOrFail();

        $paymentReceipt->reverse();

        return response()->json($paymentReceipt);
    }
}
