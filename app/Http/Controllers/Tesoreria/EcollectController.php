<?php

namespace App\Http\Controllers\Tesoreria;

use App\Models\Tesoreria\PredialTransaction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tesoreria\CreatePredialTransactionRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EcollectController extends Controller
{
    protected $base_url;
    protected $api_key;
    protected $entity_code;
    protected $service_code;

    public function __construct()
    {
        $this->base_url = env('ECOLLECT_ENV', env('APP_ENV')) === 'production'
            ? config('services.ecollect.endpoint')
            : config('services.ecollect.endpoint_local');
    }

    public function getSessionToken()
    {
        $this->api_key = tenant('ecollect_api_key');
        $this->entity_code = tenant('ecollect_entity_code');

        $response = Http::withoutVerifying()
            ->post($this->base_url . '/getSessionToken/', [
                'EntityCode' => $this->entity_code,
                'ApiKey' => $this->api_key,
            ]);

        if ($response->failed()) {
            throw new \Exception('Error obteniendo el SessionToken: ' . $response->body());
        }

        Log::info('SessionToken Response: ' . print_r($response->json(), true));

        return $response->json();
    }

    public function createTransaction1()
    {
        $this->api_key = tenant()->ecollect_api_key;
        $this->entity_code = tenant()->ecollect_entity_code;

        $sessionToken = $this->getSessionToken()['SessionToken'];
        $data = [
            "EntityCode"=>  "1076131",
            "SessionToken"=>  $sessionToken,
            "SrvCode"=>  1001,
            "TransValue"=>  1.00,
            "SrvCurrency"=> "COP",
            "URLRedirect"=>  "https://www.google.com.co/",
            "URLResponse"=>  null,
            "LangCode"=> "ES",
            "ReferenceArray"=> [
                "CC",
                ]
            ];
            $response = Http::withoutVerifying()
            ->withHeaders([
                'Authorization' => 'Bearer ' . $sessionToken,
            ])
            ->post($this->base_url . '/createTransactionPayment/', $data);

        dd($response);
    }

    public function createTransaction(CreatePredialTransactionRequest $request)
    {
        $this->api_key = tenant('ecollect_api_key');
        $this->entity_code = tenant('ecollect_entity_code');
        $this->service_code = env('ECOLLECT_ENV', env('APP_ENV')) === 'production'
            ? tenant('ecollect_service_code')
            : 1001;

        $predial_transaction = PredialTransaction::create(array_merge($request->safe()->except('extra_data'), [
            'payment_provider' => 'ecollect'
        ]));

        try {
            $sessionToken = $this->getSessionToken()['SessionToken'];

            $data = [
                'SrvCurrency' => 'COP',
                'LangCode' => 'ES',
                'ReferenceArray' => ['Factura Predial #' . $predial_transaction->factura_predial_id, $predial_transaction->uuid],
                'EntityCode' => $this->entity_code,
                'SrvCode' => $this->service_code,
                'SessionToken' => $sessionToken,
                'URLRedirect' => route('public.ecollect.review', $predial_transaction),
                'TransValue' => $predial_transaction->amount,
            ];

            $response = Http::withoutVerifying()
                ->withHeaders(['Authorization' => 'Bearer ' . $sessionToken])
                ->post($this->base_url . '/createTransactionPayment/', $data);

            $predial_transaction->update(['data_transaction' => $response->json()]);

            return response()->json($response->json());
        } catch (\Exception $e) {
            $predial_transaction->update(['status' => 'failed', 'data_transaction' => json_encode([
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTrace()
            ])]);
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Obtiene la informacion de una transaccion especifica
     *
     * @param string $transactionId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getTransactionInformation(string $transactionId)
    {
        $this->entity_code = tenant('ecollect_entity_code');

        try {
            $sessionToken = $this->getSessionToken()['SessionToken'];
            $response = Http::withoutVerifying()
                ->withHeaders(['Authorization' => 'Bearer ' . $sessionToken])
                ->post($this->base_url . '/getTransactionInformation', [
                    'EntityCode' => $this->entity_code,
                    'TicketId' => $transactionId,
                    'SessionToken' => $sessionToken
                ]);

            if ($response->failed()) {
                throw new \Exception('Error obteniendo información de la transacción: ' . $response->body());
            }

            return response()->json($response->json());
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}
