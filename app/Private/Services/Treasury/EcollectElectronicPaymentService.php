<?php

namespace App\Private\Services\Treasury;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Private\Models\Treasury\ElectronicPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Ecollect Electronic Payment Service
 */
class EcollectElectronicPaymentService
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
     * Summary of getSessionToken
     *
     * @throws \RuntimeException
     */
    protected function getSessionToken(): string
    {
        $response = Http::post($this->getEndpoint().'/getSessionToken', [
            'EntityCode' => $this->settings->entity_code,
            'ApiKey' => $this->settings->api_key,
        ]);

        $response_data = $response->json();

        if (
            $response->failed() ||
            ! isset($response_data['ReturnCode']) ||
            ! isset($response_data['SessionToken']) ||
            $response_data['ReturnCode'] != 'SUCCESS'
        ) {
            throw new \RuntimeException('Error getting SessionToken: '.$response->body());
        }

        return $response_data['SessionToken'];
    }

    public function verifySessionToken(string $sessionToken): bool
    {
        $sessionToken = $this->getSessionToken();

        $response = Http::withHeaders(['Authorization' => 'Bearer '.$sessionToken])
            ->post($this->getEndpoint().'/verifySessionToken', [
                'EntityCode' => $this->settings->entity_code,
                'SessionToken' => $sessionToken,
            ]);

        $response_data = $response->json();

        return (! $response->failed()) && $response_data['ReturnCode'] == 'SUCCESS';
    }

    /**
     * Summary of getTransactionInformation
     *
     * @throws \RuntimeException
     */
    public function getTransactionInformation(string $ticketId): array
    {
        $sessionToken = $this->getSessionToken();

        $response = Http::post($this->getEndpoint().'/getTransactionInformation', [
            'EntityCode' => $this->settings->entity_code,
            'TicketId' => $ticketId,
            'SessionToken' => $sessionToken,
        ]);

        $response_data = $response->json();

        if (
            $response->failed() ||
            ! isset($response_data['ReturnCode']) ||
            $response_data['ReturnCode'] != 'SUCCESS'
        ) {
            throw new \RuntimeException('Error getting transaction information: '.$response->body());
        }

        return $response_data;
    }

    /**
     * Create Transaction on Ecollect
     */
    public function createTransaction(ElectronicPayment $payment, ?string $redirect_url = null, ?string $webhook_url = null): bool
    {
        try {
            $sessionToken = $this->getSessionToken();

            $request_data = [
                'SrvCurrency' => $payment->currency ?? 'COP',

                'ReferenceArray' => [$payment->payable?->consecutive ?? 0, $payment->id],

                'EntityCode' => $this->settings->entity_code,

                'SrvCode' => $this->settings->service_code,

                'SessionToken' => $sessionToken,

                'TransValue' => $payment->amount,

                'URLRedirect' => $redirect_url,

                'URLResponse' => $webhook_url,
            ];

            $response = Http::post($this->getEndpoint().'/createTransactionPayment', $request_data);

            $payment->insertServiceData('create_transaction', $response->json());

            return true;
        } catch (\Throwable $e) {
            $payment->insertServiceData('create_transaction', ['exception' => (string) $e]);

            return false;
        }
    }

    /**
     * Update Transaction with Ecollect request
     */
    public function updateTransaction(?ElectronicPayment $payment, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'TicketId' => 'required',
            'TranState' => 'required',
            'TransValue' => 'required',
            'PayCurrency' => 'required',
            'CurrencyRate' => 'required',
            'BankProcessDate' => 'required',
            'ReferenceArray' => 'required|array',
        ]);

        try {
            switch($validated['TranState']) {
                case 'OK':
                    $payment->updateStatus('paid');
                case 'PENDING':
                case 'CREATED':
                    $payment->updateStatus('pending');
                default:
                    $payment->updateStatus('failed');
            }

            return response()->json(['ReturnCode' => 'SUCCESS']);
        } catch (\Throwable) {
            return response()->json(['ReturnCode' => 'FAIL_SYSTEM']);
        } finally {
            $payment->insertServiceData('update_transaction', $validated);
        }
    }
}
