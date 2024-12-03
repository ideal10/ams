<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Models\Transaccion;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Http;

class NuveiController extends Controller
{
    protected $base_url;
    protected $api_key;
    protected $api_login;

    public function __construct()
    {
        $this->base_url = env('NUVEI_ENV', env('APP_ENV')) === 'production'
            ? config('services.nuvei.endpoint')
            : config('services.nuvei.endpoint_local');
    }

    public function createTransaction(Request $request)
    {
        $this->api_key = tenant()->nuvei_api_key;
        $this->api_login = tenant()->nuvei_api_login;

        $data = $request->all();

        $unix_timestamp = now()->timestamp;
        $uniq_token_string = $this->api_key . $unix_timestamp;
        $uniq_token_hash = hash('sha256', $uniq_token_string);
        $auth_token = base64_encode($this->api_login . ';' . $unix_timestamp . ';' . $uniq_token_hash);

        try {
            //dd($data);
            $response = Http::
                withHeaders([
                    'Auth-Token' => $auth_token,
                ])
                ->post($this->base_url . '/linktopay/init_order/', $data);

            // dd($response->body());

            Transaccion::create([
                'UUID' => $data['order']['dev_reference'],
                'returnCode' => $response['detail'],
                'tokenId' => $response['data']['order']['id'],
                'returnURL' => $response['data']['payment']['payment_url'],
                'status' => 'pending'
            ]);

            return response()->json($response->json());
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Obtiene la información de una transacción especifica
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
