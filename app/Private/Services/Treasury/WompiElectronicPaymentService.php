<?php

namespace App\Private\Services\Treasury;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Private\Models\Treasury\ElectronicPayment;
use Illuminate\Support\Facades\Http;

/**
 * Wompi Electronic Payment Service
 */
class WompiElectronicPaymentService
{
    protected const PRODUCTION_ENDPOINT = '';
    protected const TEST_ENDPOINT = '';
    protected const ROUTE_PREFIX = '';

    public function __construct(
        protected ElectronicPaymentSetting $settings
    ) {
        if ($this->settings->type !== 'wompi') {
            throw new \InvalidArgumentException('Invalid payment service settings type: ' . $this->settings->type);
        }
    }

    protected function getEndpoint(): string
    {
        return $this->settings->test_mode ? self::TEST_ENDPOINT : self::PRODUCTION_ENDPOINT;
    }

    /**
     * Summary of getSessionToken
     * @throws \RuntimeException
     * @return string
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
     * @param string $ticketId
     * @throws \RuntimeException
     * @return array
     */
    public function getTransactionInformation(string $ticketId): array
    {
        $sessionToken = $this->getSessionToken();

        $response = Http::post($this->getEndpoint().'/getTransactionInformation', [
                'EntityCode' => $this->settings->entity_code,
                'TicketId' => $ticketId,
                'SessionToken' => $sessionToken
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

    public function createElectronicPayment(ElectronicPayment $payment): bool
    {
        try {
            $sessionToken = $this->getSessionToken();

            $payable = $payment->payable()->first();

            $request_data = [
                'SrvCurrency' => $payment->currency ?? 'COP',

                'ReferenceArray' => [null, $payment->id],

                'EntityCode' => $this->settings->entity_code,

                'SrvCode' => $this->settings->service_code,

                'SessionToken' => $sessionToken,

                'TransValue' => $payment->amount,

                // 'URLRedirect' => route(static::ROUTE_PREFIX.'.review', $payment->id),
                // 'URLResponse' => route(static::ROUTE_PREFIX.'.webhook'),
            ];

            $response = Http::post($this->getEndpoint().'/createTransactionPayment', $request_data);

            $payment->service_data = $response->json();
            return true;
        } catch (\Throwable $e) {
            $payment->service_data = ['exception' => (string) $e];
            return false;
        }
    }

    public function updateElectronicPayment(ElectronicPayment $payment)
    {

    }
}
