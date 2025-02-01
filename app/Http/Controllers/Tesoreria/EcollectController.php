<?php

namespace App\Http\Controllers\Tesoreria;

use App\Models\Tesoreria\PredialTransaction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tesoreria\CreatePredialTransactionRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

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

    public function createTransaction(CreatePredialTransactionRequest $request)
    {
        $this->api_key = tenant('ecollect_api_key');
        $this->entity_code = tenant('ecollect_entity_code');
        $this->service_code = env('ECOLLECT_ENV', env('APP_ENV')) === 'production'
            ? tenant('ecollect_service_code')
            : 1001;

        $predialTransaction = new PredialTransaction;
        $predialTransaction->uuid = Str::uuid7();
        $predialTransaction->payment_provider = 'ecollect';
        $predialTransaction->fill($request->validated()->except('extra_data'));
        $predialTransaction->amount = $predialTransaction->facturaPredial->data['totales']['liquidacion'];

        try {
            $sessionToken = EcollectWebhookController::getSessionToken();

            $data = [
                'SrvCurrency' => 'COP',
                'LangCode' => 'ES',
                'ReferenceArray' => ['Factura Predial #' . $predialTransaction->factura_predial_id, $predialTransaction->uuid],
                'EntityCode' => $this->entity_code,
                'SrvCode' => $this->service_code,
                'SessionToken' => $sessionToken,
                'URLRedirect' => route('public.ecollect.review', $predialTransaction),
                'TransValue' => $predialTransaction->amount,
            ];

            $response = Http::withoutVerifying()
                ->withHeaders(['Authorization' => 'Bearer ' . $sessionToken])
                ->post($this->base_url . '/createTransactionPayment/', $data);

            $transaction_data = $response->json();

            $predialTransaction->data_transaction = $transaction_data;
            $predialTransaction->save();

            return response()->json($transaction_data);
        } catch (\Exception $e) {
            $predialTransaction->status = 'failed';
            $predialTransaction->data_transaction = ['error' => $e->getMessage()];
            $predialTransaction->save();

            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}
