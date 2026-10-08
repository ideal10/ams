<?php

namespace App\Private\Http\Controllers\Api\Ecollect;

use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Services\Treasury\EcollectAgentInvoiceLookupService;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Money\Money;
use Throwable;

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

                $invoices = collect($validated['DocumentsArray'])->map(function (array $document) {
                    [$reference1, $reference2] = $document['ReferenceArray'];

                    return $this->invoices->resolve($reference1, $reference2)->first()
                        ?? throw new \RuntimeException("No matching invoice for reference [{$reference1}, {$reference2}].");
                });

                $this->assertPaidAmountMatches($invoices->all(), (string) $validated['TransValue']);

                foreach ($invoices as $invoice) {
                    $payment = ElectronicPayment::fromPayable($invoice, ['currency' => 'COP']);
                    $payment->save();
                    $payment->setServiceTransactionId($validated['TicketId']);
                    $payment->insertServiceData('ecollect_agent_notification', $validated);
                    $payment->updateStatus(TransactionStatus::SUCCEEDED);
                }

                return 'SUCCESS';
            });

            return response()->json(['ReturnCode' => $returnCode]);
        } catch (UniqueConstraintViolationException) {
            // A concurrent retry of the same ticket won the race; it is already processed.
            return response()->json(['ReturnCode' => 'SUCCESS']);
        } catch (Throwable $e) {
            Log::error('eCollect payment notification rejected: '.$e->getMessage(), [
                'ticket_id' => $validated['TicketId'],
                'exception' => $e,
            ]);

            return response()->json(['ReturnCode' => 'FAIL_SYSTEM'], 422);
        }
    }

    /**
     * @param  array<int, Invoice>  $invoices
     */
    private function assertPaidAmountMatches(array $invoices, string $reportedAmount): void
    {
        $expected = array_reduce(
            $invoices,
            fn (Money $total, Invoice $invoice) => $total->add($invoice->amount),
            MoneyFactory::zero(),
        );

        if (! MoneyFactory::equalsWholeUnits($expected, $reportedAmount)) {
            throw new \RuntimeException(sprintf(
                'Reported amount %s does not match the invoices total %s.',
                $reportedAmount,
                MoneyFactory::toWholeUnitDecimalString($expected),
            ));
        }
    }
}
