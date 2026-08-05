<?php

namespace App\Private\Http\Controllers\Api\Ecollect;

use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Services\Treasury\EcollectAgentInvoiceLookupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Pago de Factura" — eCollect ERP Agent's NotifyPayments.
 *
 * eCollect retries this call on any non-SUCCESS response, so a repeat
 * TicketId must short-circuit rather than reprocess the payment.
 */
class PaymentNotificationController extends Controller
{
    public function __construct(
        protected EcollectAgentInvoiceLookupService $invoices
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'TicketId' => 'required|string',
            'TrazabilityCode' => 'nullable|string',
            'TransValue' => 'required|numeric',
            'BankProcessDate' => 'nullable|string',
            'DocumentsArray' => 'required|array|min:1',
            'DocumentsArray.*.ReferenceArray' => 'required|array|min:2',
        ]);

        try {
            $returnCode = DB::transaction(function () use ($validated) {
                $alreadyProcessed = ElectronicPayment::where('service_transaction_id', $validated['TicketId'])->exists();

                if ($alreadyProcessed) {
                    return 'SUCCESS';
                }

                foreach ($validated['DocumentsArray'] as $document) {
                    [$reference1, $reference2] = $document['ReferenceArray'];

                    $invoice = $this->invoices->resolve($reference1, $reference2)->first();

                    if (! $invoice) {
                        throw new \RuntimeException("No matching invoice for reference [{$reference1}, {$reference2}].");
                    }

                    $payment = ElectronicPayment::fromPayable($invoice, ['currency' => 'COP']);
                    $payment->save();
                    $payment->setServiceTransactionId($validated['TicketId']);
                    $payment->insertServiceData('ecollect_agent_notification', $validated);
                    $payment->updateStatus(TransactionStatus::SUCCEEDED);
                }

                return 'SUCCESS';
            });

            return response()->json(['ReturnCode' => $returnCode]);
        } catch (\Throwable) {
            return response()->json(['ReturnCode' => 'FAIL_SYSTEM'], 422);
        }
    }
}
