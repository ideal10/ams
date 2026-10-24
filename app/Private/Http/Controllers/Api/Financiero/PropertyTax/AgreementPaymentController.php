<?php

namespace App\Private\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\Agreement;
use App\Private\Models\Treasury\PropertyTax\AgreementPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgreementPaymentController extends Controller
{
    /**
     * Payments arriving through the bridge were already booked by financiero's
     * own abono flow, so they are not posted back to it.
     *
     * financiero identifies agreements/installments by `consecutive`/`number`
     * (its own legacy int ids), not the AMS ULID.
     */
    public function store(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        $validated = $request->validate([
            'agreement_consecutive' => 'required|integer|exists:property_tax_agreements,consecutive',
            'installments' => 'required|array|min:1',
            'installments.*.number' => 'required|integer|min:1',
            'installments.*.amount' => 'required|numeric|min:0.01',
            'ip' => 'nullable|string',
        ]);

        $agreement = Agreement::where('consecutive', $validated['agreement_consecutive'])->firstOrFail();

        $numbers = array_column($validated['installments'], 'number');
        $installmentsByNumber = $agreement->installments()->whereIn('number', $numbers)->get()->keyBy('number');

        $installmentAmounts = [];
        foreach ($validated['installments'] as $row) {
            $installment = $installmentsByNumber->get($row['number']);
            abort_if($installment === null, 422, "No existe la cuota Nro. {$row['number']} en el acuerdo.");
            $installmentAmounts[$installment->id] = $row['amount'];
        }

        $payment = AgreementPayment::record(
            $agreement,
            $installmentAmounts,
            $validated['ip'] ?? $request->ip(),
            syncToFinanciero: false,
        );

        return response()->json($payment->load('installments'), 201);
    }

    public function destroy(Request $request, int $consecutive): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        $payment = AgreementPayment::where('consecutive', $consecutive)->firstOrFail();
        $payment->reverse();

        return response()->json($payment);
    }
}
