<?php

namespace App\Private\Http\Controllers\Api\Ecollect;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Services\Treasury\EcollectAgentIcaLookupService;
use App\Private\Services\Treasury\EcollectAgentInvoiceLookupService;
use App\Private\Services\Treasury\EcollectElectronicPaymentService;
use App\Private\Services\Treasury\ElectronicPaymentService;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Money\Money;
use RuntimeException;
use Throwable;

/**
 * "Pago de Factura" — eCollect ERP Agent's NotifyPayments.
 *
 * The endpoint is unauthenticated (eCollect does not sign these calls), so a
 * notification is only acted on once eCollect itself confirms the TicketId
 * is a paid transaction for the reported value. eCollect retries this call
 * on any non-SUCCESS response, so a ticket already recorded short-circuits
 * rather than reprocessing the payment.
 *
 * A document whose `ServiceCode` is the tenant's ICA service code settles
 * an installment of a Financiero ICA liquidation; anything else is a
 * property tax invoice.
 */
class PaymentNotificationController extends Controller
{
    public function __construct(
        protected EcollectAgentInvoiceLookupService $invoices,
        protected EcollectAgentIcaLookupService $icaPayments,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'EntityCode' => 'required|string',
            'TicketId' => 'required|string',
            'TrazabilityCode' => 'nullable|string',
            'TransValue' => 'required|numeric',
            'TranState' => 'nullable|string',
            'BankProcessDate' => 'nullable|string',
            'SessionToken' => 'nullable|string',
            'DocumentsArray' => 'required|array|min:1',
            'DocumentsArray.*.ServiceCode' => 'nullable|string',
            'DocumentsArray.*.ReferenceArray' => 'required|array|min:2',
        ]);

        try {
            if ($this->isRecorded($validated['TicketId'])) {
                return $this->respond('SUCCESS');
            }

            $setting = app(ElectronicPaymentService::class)->latestSettingForType('ecollect')
                ?? throw new RuntimeException('The tenant has no active eCollect setting.');

            if (($validated['TranState'] ?? 'OK') !== 'OK') {
                throw new RuntimeException("Notification TranState is {$validated['TranState']}, not OK.");
            }

            $verification = app(EcollectElectronicPaymentService::class, ['settings' => $setting])
                ->verifyAgentNotification($validated);

            $returnCode = DB::transaction(function () use ($validated, $setting, $verification) {
                if ($this->isRecorded($validated['TicketId'])) {
                    return 'SUCCESS';
                }

                $payables = collect($validated['DocumentsArray'])
                    ->map(fn (array $document) => $this->resolveDocument($document, $setting));

                $this->assertPaidAmountMatches($payables, (string) $validated['TransValue']);

                foreach ($payables as $payable) {
                    if (! $payable->exists) {
                        $payable->save();
                    }

                    $payment = ElectronicPayment::fromPayable($payable, ['currency' => 'COP', 'provider' => 'ecollect']);
                    $payment->save();
                    $payment->setServiceTransactionId($validated['TicketId']);
                    $payment->insertServiceData('ecollect_agent_notification', $validated);
                    $payment->insertServiceData('ecollect_agent_verification', $verification);
                    $payment->updateStatus(TransactionStatus::SUCCEEDED);
                }

                return 'SUCCESS';
            });

            return $this->respond($returnCode);
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent retry of the same ticket won the race; anything else is a different payment colliding.
            if ($this->isRecorded($validated['TicketId'])) {
                return $this->respond('SUCCESS');
            }

            return $this->reject($validated, $e);
        } catch (Throwable $e) {
            return $this->reject($validated, $e);
        }
    }

    private function isRecorded(string $ticketId): bool
    {
        return ElectronicPayment::where('service_transaction_id', $ticketId)->exists();
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function resolveDocument(array $document, ElectronicPaymentSetting $setting): Model
    {
        [$reference1, $reference2] = $document['ReferenceArray'];
        $reference3 = $document['ReferenceArray'][2] ?? null;

        if (filled($setting->ica_service_code) && ($document['ServiceCode'] ?? null) === $setting->ica_service_code) {
            return $this->icaPayments->resolve($reference1, $reference2, $reference3)->first()
                ?? throw new RuntimeException("No matching ICA installment for reference [{$reference1}, {$reference2}, {$reference3}].");
        }

        return $this->invoices->resolve($reference1, $reference2)->first()
            ?? throw new RuntimeException("No matching invoice for reference [{$reference1}, {$reference2}].");
    }

    /**
     * @param  Collection<int, Model>  $payables
     */
    private function assertPaidAmountMatches(Collection $payables, string $reportedAmount): void
    {
        $expected = $payables->reduce(
            fn (Money $total, Model $payable) => $total->add($payable->amount),
            MoneyFactory::zero(),
        );

        if (! MoneyFactory::equalsWholeUnits($expected, $reportedAmount)) {
            throw new RuntimeException(sprintf(
                'Reported amount %s does not match the documents total %s.',
                $reportedAmount,
                MoneyFactory::toWholeUnitDecimalString($expected),
            ));
        }
    }

    private function respond(string $returnCode): JsonResponse
    {
        return response()->json(['ReturnCode' => $returnCode]);
    }

    /**
     * Fails closed: eCollect keeps retrying a non-SUCCESS answer.
     *
     * @param  array<string, mixed>  $validated
     */
    private function reject(array $validated, Throwable $e): JsonResponse
    {
        Log::error('eCollect payment notification rejected: '.$e->getMessage(), [
            'ticket_id' => $validated['TicketId'],
            'exception' => $e,
        ]);

        return response()->json(['ReturnCode' => 'FAIL_SYSTEM', 'ReturnDesc' => 'Payment notification rejected.'], 422);
    }
}
