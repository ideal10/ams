<?php

namespace App\Office\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Support\Money\MoneyFactory;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentReceiptController extends Controller
{
    /**
     * financiero identifies invoices/authorized invoices by their
     * `consecutive` (its `idpredial` / `id_recaudo`), not the AMS ULID. It may
     * send its own cash receipt number and how the money splits over fiscal
     * years and concepts (`allocation`); when it does, the allocation must
     * settle the document, and the ledger keeps that split instead of its own.
     */
    public function store(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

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

        $payable = isset($validated['authorized_invoice_consecutive'])
            ? AuthorizedInvoice::notAnnulled()->where('consecutive', $validated['authorized_invoice_consecutive'])->firstOrFail()
            : Invoice::notAnnulled()->where('consecutive', $validated['invoice_consecutive'])->firstOrFail();

        if (isset($validated['allocation'])) {
            $this->assertAllocationSettles($payable, (float) $validated['amount'], $validated['allocation']);
        }

        $receipt = PaymentReceipt::record(
            $payable,
            $validated['amount'],
            $validated['ip'] ?? $request->ip(),
            financieroReceiptNumber: $validated['financiero_receipt_number'] ?? null,
            allocation: $validated['allocation'] ?? null,
        );

        return response()->json($receipt, 201);
    }

    /**
     * A receipt that says how its money splits over fiscal years and concepts
     * must add up to its amount and settle every year of the document: AMS
     * does not take partial payments yet, so each year's allocation must
     * equal what Financiero was told the year costs (whole pesos).
     *
     * @param  list<array{fiscal_year: int, concept: string, amount: numeric}>  $allocation
     */
    private function assertAllocationSettles(Invoice|AuthorizedInvoice $payable, float $amount, array $allocation): void
    {
        $allocated = collect($allocation)->groupBy('fiscal_year')->map(fn ($lines) => round($lines->sum('amount'), 2));

        if (round($allocated->sum(), 2) !== round($amount, 2)) {
            throw ValidationException::withMessages(['allocation' => "The allocation ({$allocated->sum()}) does not add up to the amount ({$amount})."]);
        }

        $payable->load(['assessments.details', 'assessments.record']);
        $owed = collect(app(YearAmounts::class)->forDocument($payable))
            ->mapWithKeys(fn (array $year) => [$year['fiscal_year'] => (float) MoneyFactory::toWholeUnitDecimalString($year['total'])]);

        if ($allocated->keys()->sort()->values()->all() !== $owed->keys()->sort()->values()->all()) {
            throw ValidationException::withMessages(['allocation' => 'The allocation must cover exactly the fiscal years of the document: '.$owed->keys()->implode(', ').'.']);
        }

        foreach ($owed as $fiscalYear => $total) {
            if (round($allocated[$fiscalYear], 2) !== round($total, 2)) {
                throw ValidationException::withMessages(['allocation' => "Fiscal year {$fiscalYear} is allocated {$allocated[$fiscalYear]} but owes {$total}; partial payments are not supported."]);
            }
        }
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
