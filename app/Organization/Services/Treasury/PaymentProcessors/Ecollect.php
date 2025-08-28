<?php

namespace App\Organization\Services\Treasury\PaymentProcessors;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Ecollect Service
 */
class Ecollect {
    protected string $base_url;
    protected bool $is_local;
    protected string $api_key;
    protected string $entity_code;
    protected string $service_code;

    public function __construct()
    {
        $this->is_local = false; //env('ECOLLECT_ENV', env('APP_ENV', 'local')) === 'local';

        $this->base_url = 'https://m.e-collect.com'; /*$this->is_local
            ? config('services.ecollect.endpoint_local')
            : config('services.ecollect.endpoint');*/

        $this->base_url .= '/app_express/api';

        $this->api_key = "426869573472324D7A3573496233584948612B754A50375745303239746A4B6C";//tenant('ecollect_api_key') ?? '';
        $this->entity_code = "1076140";//tenant('ecollect_entity_code') ?? '';

        $this->service_code = 1001; /*$this->is_local
            ? 1001 // Default service code for local or testing environments
            : tenant('ecollect_service_code') ?? '';*/
    }

    public function setServiceCode(string $service_code): void
    {
        $this->service_code = $service_code;
    }

    public function getSessionToken(): string
    {
        $response = Http::post($this->base_url . '/getSessionToken', [
            'EntityCode' => $this->entity_code,
            'ApiKey' => $this->api_key,
        ]);

        if ($response->failed()) {
            throw new \Exception('Error obtaining SessionToken: ' . print_r($response, true));
        }

        $data = $response->json();

        if (!$data['SessionToken']) {
            throw new \Exception('SessionToken not found in response: ' . print_r($response->body(), return: true));
        }

        return $data['SessionToken'];
    }

    public function getTransactionInformation(string $ticket_id): array
    {
        $session_token = $this->getSessionToken();

        $response = Http::withHeaders(['Authorization' => 'Bearer ' . $session_token])
            ->post($this->base_url . '/getTransactionInformation', [
                'EntityCode' => $this->entity_code,
                'SessionToken' => $session_token,
                'TicketId' => $ticket_id,
            ]);

        if ($response->failed()) {
            throw new \Exception('Error obtaining transaction information: ' . print_r($response, true));
        }

        return $response->json();
    }

    public function createTransactionPayment(string $ulid, float $transaction_amount, string $invoice, Carbon $invoice_due_date, array $reference_array, ?string $redirect_to = null): array
    {
        $session_token = $this->getSessionToken();

        $response = Http::withHeaders(['Authorization' => 'Bearer ' . $session_token])
            ->post($this->base_url . '/createTransactionPayment', [
                'SessionToken' => $session_token,
                'EntityCode' => $this->entity_code,
                'SrvCode' => $this->service_code,
                'SrvCurrency' => 'COP',
                'LangCode' => 'ES',
                'TransValue' => $transaction_amount,
                'ReferenceArray' => $reference_array,
                'Invoice' => $ulid,
                'InvoiceDueDate' => $invoice_due_date->format('YmdHis'),
                'URLRedirect' => $redirect_to,
                'URLResponse' => route('org.api.v1.treasury.update_payment.ecollect', $ulid),
            ]);

        if ($response->failed()) {
            throw new \Exception('Error creating transaction payment: ' . print_r($response, true));
        }

        return $response->json();
    }

    public function handleWebhookTransactionResponse(string $ulid, Request $request): array
    {
        $data = $request->all();

        $log = [
            'ulid' => $ulid,
            'timestamp' => now(),
            'data' => $data,
            'is_local' => $this->is_local,
            'entity_code' => $this->entity_code,
            'service_code' => $this->service_code,
        ];

        Log::info('Received Ecollect Webhook: ' . print_r($log, true));

        return [$log, $data];
    }
}
