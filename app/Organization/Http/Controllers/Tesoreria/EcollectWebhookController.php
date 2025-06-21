<?php

namespace App\Organization\Http\Controllers\Tesoreria;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Organization\Helpers\Tesoreria\PredialTransactionContabilidad;
use App\Organization\Models\Tesoreria\PredialTransaction;
use App\Http\Controllers\Controller;

class EcollectWebhookController extends Controller
{
    public static function getSessionToken()
    {
        $base_url = env('ECOLLECT_ENV', env('APP_ENV')) === 'production'
            ? config('services.ecollect.endpoint')
            : config('services.ecollect.endpoint_local');
        $api_key = tenant('ecollect_api_key');
        $entity_code = tenant('ecollect_entity_code');

        $response = Http::post($base_url . '/getSessionToken', [
            'EntityCode' => $entity_code,
            'ApiKey' => $api_key,
        ]);

        if ($response->failed()) {
            throw new \Exception('Error obteniendo el SessionToken: ' . $response->body());
        }

        return $response->json()['SessionToken'];
    }

    public static function getTransactionInformation(string $transactionId)
    {
        $base_url = env('ECOLLECT_ENV', env('APP_ENV')) === 'production'
            ? config('services.ecollect.endpoint')
            : config('services.ecollect.endpoint_local');
        $entity_code = tenant('ecollect_entity_code');

        $sessionToken = static::getSessionToken();
        $response = Http::withHeaders(['Authorization' => 'Bearer ' . $sessionToken])
            ->post($base_url . '/getTransactionInformation', [
                'EntityCode' => $entity_code,
                'TicketId' => $transactionId,
                'SessionToken' => $sessionToken
            ]);

        if ($response->failed()) {
            throw new \Exception('Error obteniendo información de la transacción: ' . $response->body());
        }

        return $response->json();
    }

    public static function handleTransaction($data): Response
    {
        $predialTransaction = PredialTransaction::where('uuid', $data['ReferenceArray'][1])->first();

        if ($predialTransaction->status === 'success') {
            return response()->noContent(200);
        }

        if ($data['ReturnCode'] !== 'SUCCESS') {
            $predialTransaction->status = 'failed';
            $predialTransaction->data_webhook = $data;
            $predialTransaction->save();

            abort(400, 'Error en la transaccion');
        }

        switch ($data['TranState']) {
            case 'OK':
                $predialTransaction->facturaPredial->pay();

                $predialContabilidad = new PredialTransactionContabilidad;
                $predialContabilidad->transferenciaAprovada($predialTransaction);

                $predialTransaction->status = 'success';
                $predialTransaction->data_webhook = $data;
                $predialTransaction->save();
                break;

            default:
                Log::warning('Transaction status unknown: ' . $data['TranState']);
            case 'CREATED':
            case 'BANK':
            case 'CAPTURED':
            case 'PENDING':
                $predialTransaction->status = 'pending';
                $predialTransaction->data_webhook = $data;
                $predialTransaction->save();
                break;

            case 'FAILED':
            case 'EXPIRED':
            case 'NOT_AUTHORIZED':
                $predialTransaction->status = 'failed';
                $predialTransaction->data_webhook = $data;
                $predialTransaction->save();
                break;
        }

        return response()->noContent(200);
    }

    public function handleWebhook(Request $request)
    {
        $webhook_data = $request->validate([
            'TicketId' => ['required', 'string'],
            'TranState' => ['required', 'string'],
            'ReturnCode' => ['required', 'string'],
            'ReferenceArray' => ['required', 'array', 'min:2'],
        ]);

        $response = static::handleTransaction($webhook_data);

        Log::info('ecollect webhook transaction details: ' . print_r($webhook_data, true));

        return $response;
    }
}
