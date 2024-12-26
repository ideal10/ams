<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Models\Transaccion;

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
        $response = Http::withoutVerifying()->post($this->base_url . '/getSessionToken/', [
            'EntityCode' => $this->entity_code,
            'ApiKey' => $this->api_key,
        ]);

        if ($response->failed()) {
            throw new \Exception('Error obteniendo el SessionToken: ' . $response->body());
        }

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

    public function createTransaction(Request $request)
    {
        $this->api_key = tenant('ecollect_api_key');
        $this->entity_code = tenant('ecollect_entity_code');
        $this->service_code = env('ECOLLECT_ENV', env('APP_ENV')) === 'production'
            ? 1001
            : tenant('ecollect_service_code');

        $data = array_merge($request->validate([
            'TransValue' => 'required|numeric',
            'UUID' => 'required|string',
        ]), [
            'SrvCurrency' => 'COP',
            'LangCode' => 'ES',
            'ReferenceArray' => ['CC'],
            'EntityCode' => $this->entity_code,
            'SrvCode' => $this->service_code,
            'URLRedirect' => route('public.ecollect.review', ['uuid' => $request->input('UUID')])
        ]);

        try {
            $sessionToken = $this->getSessionToken()['SessionToken'];
            $data['SessionToken'] = $sessionToken;

            $response = Http::withoutVerifying()
                    ->withHeaders([
                        'Authorization' => 'Bearer ' . $sessionToken,
                    ])
                    ->post($this->base_url . '/createTransactionPayment/', $data);

            Transaccion::create([
                'UUID' => $request->input('UUID'),
                'returnCode' => $response['ReturnCode'],
                'tokenId' => $response['TicketId'],
                'returnURL' => $response['eCollectUrl'],
                'status' => 'PENDING'
            ]);

            return response()->json($response->json());
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Obtiene la informaci n de una transacci n especifica
     *
     * @param \Illuminate\Http\Request $request
     * @param string $transactionId
     * @return \Illuminate\Http\Response
     */
    public function getTransactionInformation(Request $request, string $transactionId)
    {
        try {
            $sessionToken = $this->getSessionToken()['SessionToken'];
            $response = Http::withoutVerifying()
            ->withHeaders([
                'Authorization' => 'Bearer ' . $sessionToken,
            ])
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
