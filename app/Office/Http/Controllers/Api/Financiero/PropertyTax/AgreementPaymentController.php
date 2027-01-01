<?php

namespace App\Office\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Financiero\Bridge\Contract;
use App\Office\Services\Financiero\Bridge\Inbound\AgreementPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgreementPaymentController extends Controller
{
    public function __construct(private AgreementPayments $payments) {}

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

        if (Contract::isSpokenBy($request)) {
            return $this->payments->record($request)->toResponse();
        }

        $validated = $request->validate([
            'agreement_consecutive' => 'required|integer|exists:property_tax_agreements,consecutive',
            'installments' => 'required|array|min:1',
            'installments.*.number' => 'required|integer|min:1|distinct',
            'installments.*.amount' => 'required|numeric|min:0.01',
            'ip' => 'nullable|string',
        ]);

        $payment = $this->payments->recordFromOldRelease((int) $validated['agreement_consecutive'], $validated['installments'], $validated['ip'] ?? $request->ip());

        return response()->json($payment->load('installments'), 201);
    }

    public function reverse(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        return $this->payments->reverse($request)->toResponse();
    }

    public function destroy(Request $request, int $consecutive): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        $payment = AgreementPayment::where('consecutive', $consecutive)->firstOrFail();
        $payment->reverse();

        return response()->json($payment);
    }
}
