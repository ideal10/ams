<?php

namespace App\Private\Services\Treasury;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Ecollect Electronic Payment Service
 */
class EcollectElectronicPaymentService implements ElectronicPaymentGateway
{
    protected const PRODUCTION_ENDPOINT = 'https://m.e-collect.com/app_express/api';

    protected const TEST_ENDPOINT = 'https://test1.e-collect.com/app_express/api';

    protected const ROUTE_PREFIX = '';

    public function __construct(
        protected ElectronicPaymentSetting $settings
    ) {
        if ($this->settings->type !== 'ecollect') {
            throw new \InvalidArgumentException('Invalid payment service settings type: '.$this->settings->type);
        }
    }

    protected function getEndpoint(): string
    {
        return $this->settings->test_mode ? self::TEST_ENDPOINT : self::PRODUCTION_ENDPOINT;
    }

    /**
     * @throws \Exception
     */
    protected function getSessionToken(): string
    {
        $response = Http::post($this->getEndpoint().'/getSessionToken', data: [
            'EntityCode' => $this->settings->entity_code,
            'ApiKey' => $this->settings->api_key,
        ])->throw();

        $validated_response = Validator::make($response->json(), [
            'ReturnCode' => 'required',
            'SessionToken' => 'required',
        ])->validate();

        if ($validated_response['ReturnCode'] !== 'SUCCESS') {
            throw new \RuntimeException('eCollect getSessionToken error: '.$validated_response['ReturnCode']);
        }

        return $validated_response['SessionToken'];
    }

    public function verifySessionToken(string $sessionTokenToVerify, ?string $ticketIdToVerify = null, ?string $sessionToken = null): bool
    {
        $sessionToken ??= $this->getSessionToken();

        $response = Http::post($this->getEndpoint().'/verifySessionToken', \array_filter([
            'EntityCode' => $this->settings->entity_code,
            'SessionToken' => $sessionToken,
            'SessionTokenToVerify' => $sessionTokenToVerify,
            'TicketIdToVerify' => $ticketIdToVerify,
        ], fn ($x) => $x !== null));

        $response_data = $response->json();

        return (! $response->failed()) && $response_data['ReturnCode'] == 'SUCCESS';
    }

    /**
     * @throws \Exception
     */
    public function getTransactionInformation(string $ticketId): array
    {
        $sessionToken = $this->getSessionToken();
        $response = Http::post($this->getEndpoint().'/getTransactionInformation', data: [
            'EntityCode' => $this->settings->entity_code,
            'TicketId' => $ticketId,
            'SessionToken' => $sessionToken,
        ])->throw();

        $transaction = $response->json();

        // `validate()` would return only the checked keys, dropping the transaction's own fields.
        Validator::make($transaction, ['ReturnCode' => 'required'])->validate();

        if ($transaction['ReturnCode'] !== 'SUCCESS') {
            throw new \RuntimeException('eCollect getTransactionInformation error: '.$transaction['ReturnCode']);
        }

        return $transaction;
    }

    /**
     * Confirms with eCollect that an ERP Agent `NotifyPayments` call is real.
     *
     * Unlike the checkout webhook (`updateTransaction`), the agent call carries
     * no SessionToken to verify, and its endpoint is unauthenticated, so the
     * `TicketId` is checked directly with eCollect: its own record of the
     * ticket must be paid (`OK`), for the reported value and trazability
     * code. If the caller does send a SessionToken, it gets the same
     * `verifySessionToken` check the webhook applies. Anything eCollect cannot
     * confirm throws, so the caller fails closed and eCollect retries.
     *
     * @param  array<string, mixed>  $notification
     * @return array<string, mixed> eCollect's own record of the ticket
     *
     * @throws \RuntimeException
     */
    public function verifyAgentNotification(array $notification): array
    {
        $ticketId = (string) $notification['TicketId'];

        if (($notification['EntityCode'] ?? null) !== $this->settings->entity_code) {
            throw new \RuntimeException('eCollect notification is for another EntityCode.');
        }

        if (filled($notification['SessionToken'] ?? null) && ! $this->verifySessionToken((string) $notification['SessionToken'], $ticketId)) {
            throw new \RuntimeException('eCollect notification SessionToken verification failed.');
        }

        $transaction = $this->getTransactionInformation($ticketId);

        if (($transaction['TranState'] ?? null) !== 'OK') {
            throw new \RuntimeException('eCollect reports ticket '.$ticketId.' as '.($transaction['TranState'] ?? 'unknown').', not paid.');
        }

        if (! isset($transaction['TransValue']) || ! MoneyFactory::fromDecimalString((string) $transaction['TransValue'])->equals(MoneyFactory::fromDecimalString((string) $notification['TransValue']))) {
            throw new \RuntimeException('eCollect reports a different value for ticket '.$ticketId.'.');
        }

        $reportedTrazability = $transaction['TrazabilityCode'] ?? null;

        if (filled($reportedTrazability) && filled($notification['TrazabilityCode'] ?? null) && $reportedTrazability !== $notification['TrazabilityCode']) {
            throw new \RuntimeException('eCollect reports a different TrazabilityCode for ticket '.$ticketId.'.');
        }

        return $transaction;
    }

    /**
     * Create Transaction on eCollect
     *
     * @throws \Exception
     */
    public function createTransaction(ElectronicPayment $payment): bool
    {
        try {
            $sessionToken = $this->getSessionToken();
            $response = Http::post($this->getEndpoint().'/createTransactionPayment', data: [
                'EntityCode' => $this->settings->entity_code,
                'SessionToken' => $sessionToken,
                'SrvCode' => $this->settings->service_code,
                'TransValue' => MoneyFactory::toWholeUnitDecimalString($payment->amount),
                'SrvCurrency' => $payment->currency ?? 'COP',
                'URLRedirect' => $payment->redirect_url,
                'URLResponse' => route('private.api.v1.electronic-payments.ecollect.webhook', ['electronicPayment' => $payment]),
                'ReferenceArray' => [
                    $payment->payable?->consecutive ?? 0,
                    $payment->id,
                ],
            ])->throw();

            $validated_response = Validator::make($response->json(), [
                'ReturnCode' => 'required',
                'TicketId' => 'required',
                'eCollectUrl' => 'required',
                'PayCurrency' => 'sometimes',
                'CurrencyRate' => 'sometimes|numeric',
                'BankProcessDate' => 'sometimes',
            ])->validate();

            if ($validated_response['ReturnCode'] !== 'SUCCESS') {
                throw new \RuntimeException('eCollect createTransactionPayment error: '.$validated_response['ReturnCode']);
            }

            $payment->payment_url = $validated_response['eCollectUrl'];
            $payment->service_transaction_id = $validated_response['TicketId'];
            $payment->insertServiceData('create_transaction', $validated_response);
            $payment->updateStatus(TransactionStatus::PROCESSING);

            return true;
        } catch (\Throwable $e) {
            $payment->insertServiceData('create_transaction', ['exception' => (string) $e]);
            $payment->status = TransactionStatus::ERROR;
            $payment->save();

            return false;
        }
    }

    /**
     * Update Transaction with Ecollect request
     */
    public function updateTransaction(?ElectronicPayment $payment, Request $request): JsonResponse
    {
        try {
            if ($payment === null) {
                throw new \InvalidArgumentException;
            }

            $validated = $request->validate([
                'SessionToken' => 'required|string',
                'TicketId' => 'required',
                'TranState' => 'required',
                'TransValue' => 'required',
                'PayCurrency' => 'sometimes',
                'CurrencyRate' => 'sometimes|numeric',
                'BankProcessDate' => 'sometimes',
                'ReferenceArray' => 'sometimes|array',
            ]);

            if (! $this->verifySessionToken($validated['SessionToken'], $validated['TicketId'])) {
                throw new \RuntimeException('eCollect webhook SessionToken verification failed.');
            }

            $status = match ($validated['TranState']) {
                'OK' => TransactionStatus::SUCCEEDED,
                'NOT_AUTHORIZED' => TransactionStatus::DECLINED,
                'BANK', 'PENDING', 'CAPTURED', 'CREATED', 'ENROLLED' => TransactionStatus::PROCESSING,
                'CANCELLED' => TransactionStatus::CANCELLED,
                'EXPIRED' => TransactionStatus::EXPIRED,
                default => TransactionStatus::ERROR,
            };

            if ($status === TransactionStatus::SUCCEEDED && ! MoneyFactory::equalsWholeUnits($payment->amount, (string) $validated['TransValue'])) {
                throw new \RuntimeException("eCollect reported {$validated['TransValue']} but the payment is for ".MoneyFactory::toWholeUnitDecimalString($payment->amount).'.');
            }

            $payment->insertServiceData('update_transaction', $validated);
            $payment->updateStatus($status);

            return response()->json(['ReturnCode' => 'SUCCESS']);
        } catch (\Throwable $e) {
            Log::warning('eCollect webhook rejected: '.$e->getMessage(), ['electronic_payment_id' => $payment?->id]);

            $payment?->insertServiceData('update_transaction', ['exception' => (string) $e]);
            $payment?->save();

            return response()->json(
                ['ReturnCode' => 'FAIL_SYSTEM'],
                status: 422);
        }
    }
}
