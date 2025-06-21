<?php

namespace App\Organization\Http\Controllers\Tesoreria;

use App\Organization\Models\Tesoreria\PredialTransaction;
use App\Http\Controllers\Controller;
use App\Organization\Http\Requests\Tesoreria\CreatePredialTransactionRequest;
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
        $predialTransaction->fill($request->safe()->except('extra_data'));
        $predialTransaction->amount = $predialTransaction->facturaPredial->data['totales']['liquidacion'];

        $predialTransaction->save();

        try {
            $sessionToken = EcollectWebhookController::getSessionToken();

            $data = [
                'SrvCurrency' => 'COP',
                'LangCode' => 'ES',
                'ReferenceArray' => ['Factura Predial #' . $predialTransaction->factura_predial_id, $predialTransaction->uuid],
                'EntityCode' => $this->entity_code,
                'SrvCode' => $this->service_code,
                'SessionToken' => $sessionToken,
                'TransValue' => $predialTransaction->amount,
                'URLRedirect' => route('public.ecollect.review', $predialTransaction),
                'URLResponse' => route('public.ecollect.webhook'),
            ];

            $response = Http::withHeaders(['Authorization' => 'Bearer ' . $sessionToken])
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

    public function reviewPayment(PredialTransaction $predialTransaction)
    {
        return inertia('Public/Ecollect/Review', ['data' => $predialTransaction->data_webhook]);

        /* // TODO: Mover a un job que corra cada 15 minutos

        if ($predialTransaction->status === 'success') {
            return inertia('Public/Ecollect/Review', ['data' => $predialTransaction->data_webhook]);
        }

        $tokenId = $predialTransaction->data_transaction['TicketId'];
        $transaction = $this->getTransactionInformation($tokenId);

        if (!array_key_exists('error', $transaction) && isset($transaction)) {
            // Procesar la información de la transacción
            if ($transaction['ReturnCode'] === 'SUCCESS') {
                switch ($transaction['TranState']) {
                    case 'OK':
                        $predialTransaction->facturaPredial->pay();
                        $this->transferenciaAprovada($transaction, $predialTransaction->facturaPredial->id, $request->user()?->id);
                        $predialTransaction->update(['status' => 'success', 'data_webhook' => $transaction]);
                        break;
                    case 'CREATED':
                    case 'BANK':
                    case 'CAPTURED':
                    case 'PENDING':
                        $predialTransaction->update(['status' => 'pending', 'data_webhook' => $transaction]);
                        break;
                    default:
                        Log::warning('Transaction status unknown: ' . $transaction['TranStatus']);
                    case 'FAILED':
                    case 'EXPIRED':
                    case 'NOT_AUTHORIZED':
                        $predialTransaction->update(['status' => 'failed', 'data_webhook' => $transaction]);
                        break;
                }
            } else {
                $predialTransaction->update(['status' => 'failed', 'data_webhook' => $transaction]);
            }

            Log::info('Transaction details', $transaction);
            return inertia('Public/Ecollect/Review', ['data' => $transaction]);
        } else {
            $predialTransaction->update(['status' => 'failed', 'data_webhook' => $transaction]);
            throw new \Exception('Error obteniendo información de la transacción'); // TODO: FIXME
        }

        */
    }
}
