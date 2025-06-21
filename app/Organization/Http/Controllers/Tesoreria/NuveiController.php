<?php

namespace App\Organization\Http\Controllers\Tesoreria;

use App\Organization\Models\Tesoreria\PredialTransaction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class NuveiController extends Controller
{
    protected $base_url;
    protected $api_key;
    protected $api_login;

    public function __construct()
    {
        $this->base_url = env('NUVEI_ENV', env('APP_ENV', 'local')) === 'production'
            ? config('services.nuvei.endpoint')
            : config('services.nuvei.endpoint_local');
    }

    public function createTransaction(Request $request)
    {
        $this->api_key = tenant()->nuvei_api_key;
        $this->api_login = tenant()->nuvei_api_login;

        $data = array_merge_recursive($request->all(), [
            'user' => [
                'email' => 'mail@example.com'
            ],
            'order' => [
                'installments_type' => -1,
                'currency' => 'COP',
                'vat' => 0
            ],
            'configuration' => [
                'partial_payment' => false,
                'expiration_days' => 1,
                'allowed_payment_methods' => ['All']
            ]
        ]);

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

            if (! array_key_exists('order', $response['data']))
            {
                dd($response);
            }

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

    public function reviewPayment(Request $request)
    {
        $data = $request->all();

        if (! $request->has('uuid')) {
            return response()->json([
                'error' => 'uuid is required'
            ], 400);
        }

        $transaccion = Transaccion::where('UUID', $data['uuid'])
            ->latest()
            ->first();

        return inertia('Public/Nuvei/Review', ['transaccion' => $transaccion]);
    }
}
