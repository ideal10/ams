<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class EcollectService
{
    protected $baseUrl;
    protected $apiKey;
    protected $entityCode;

    public function __construct()
    {
        $this->baseUrl = config('services.ecollect.api_url');
        $this->apiKey = config('services.ecollect.api_key');
        $this->entityCode = config('services.ecollect.entity_code');
    }

    public function getSessionToken()
    {

        /* $response = Http::post("{$this->baseUrl}/getSessionToken", [
            'EntityCode' => $this->entityCode,
            'ApiKey' => $this->apiKey,
        ]); */


        $response = Http::withoutVerifying()->post("{$this->baseUrl}/getSessionToken", [
            'EntityCode' => $this->entityCode,
            'ApiKey' => $this->apiKey,
        ]);

        if ($response->failed()) {
            throw new \Exception('Error obteniendo el SessionToken: ' . $response->body());
        }

        return $response->json();
    }

    public function createTransaction(array $data, string $sessionToken)
    {
        $response = Http::withoutVerifying()
                    ->withHeaders([
                        'Authorization' => "Bearer {$sessionToken}",
                    ])
                    ->post("{$this->baseUrl}/createTransactionPayment", $data);

        return $response->json();
    }

    public function getTransactionInformation(string $transactionId, string $sessionToken)
    {
        $response = Http::withoutVerifying()
            ->withHeaders([
                'Authorization' => "Bearer {$sessionToken}",
            ])
            ->post("{$this->baseUrl}/getTransactionInformation", [
            'EntityCode' => $this->entityCode,
            'TicketId' => $transactionId,
            'SessionToken' => $sessionToken
        ]);

        if ($response->failed()) {
            throw new \Exception('Error obteniendo información de la transacción: ' . $response->body());
        }

        return $response->json();
    }
}
