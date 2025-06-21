<?php

namespace App\Organization\Http\Controllers\Tesoreria;

use App\Organization\Helpers\Tesoreria\PredialTransactionContabilidad;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Organization\Models\Tesoreria\PredialTransaction;

class WompiWebhookController extends Controller
{
    public function handleWebhook(Request $request)
    {
        $webhook_data = $request->validate([
            'event' => ['required'],
            'data' => ['required', 'array'],
            'data.transaction' => ['required', 'array'],
            'environment' => ['required'],
            'signature' => ['required', 'array'],
            'timestamp' => ['required'],
        ]);

        $transaction = $webhook_data['data']['transaction'];

        $predialTransaction = PredialTransaction::where('uuid', $transaction['reference'])->first();

        if ($predialTransaction === null) {
            Log::error('Transaction not found: ' . print_r($webhook_data, true));
            abort(404, 'Transaction not found');
        }

        if ($webhook_data['event'] !== 'transaction.updated') {
            Log::error('Invalid event: ' . $predialTransaction->uuid);
            abort(400, 'Invalid event');
        }

        if ($webhook_data['environment'] !== 'prod') {
            Log::error('Invalid environment: ' . $predialTransaction->uuid);
            abort(400, 'Invalid environment');
        }

        $events_secret = tenant()->wompi_events_secret;

        $incoming_checksum = $webhook_data['signature']['checksum'];
        $properties = array_map(fn ($x) => explode('.', $x), $webhook_data['signature']['properties']);

        foreach ($properties as $property) {
            $value = $webhook_data['data'];
            foreach ($property as $key) {
                $value = $value[$key];
            }
            $checksum_properties[] = $value;
        }

        $checksum = implode($checksum_properties)
            . $webhook_data['timestamp']
            . $events_secret;

        if (! hash_equals(hash('sha256', $checksum), $incoming_checksum)) {
            Log::error('Invalid signature: ' . $predialTransaction->uuid);
            abort(403, 'Invalid signature');
        }

        $predialTransaction->data_webhook = $webhook_data;

        if ($transaction['status'] === 'APPROVED') {
            if ($predialTransaction->status === 'success') {
                Log::warning('Duplicate approved event: ' . $predialTransaction->uuid);
            } else {
                $predialTransaction->facturaPredial->pay();

                $predialContabilidad = new PredialTransactionContabilidad;
                $predialContabilidad->transferenciaAprovada($predialTransaction);
            }

            $predialTransaction->status = 'success';
        } else if ($transaction['status'] === 'PENDING') {
            $predialTransaction->status = 'pending';
        } else {
            $predialTransaction->status = 'failed';
        }

        $predialTransaction->save();
    }

    public function handleSandboxWebhook(Request $request)
    {
        $webhook_data = $request->validate([
            'event' => ['required'],
            'data' => ['required', 'array'],
            'data.transaction' => ['required', 'array'],
            'environment' => ['required'],
            'signature' => ['required', 'array'],
            'timestamp' => ['required'],
        ]);

        $transaction = $webhook_data['data']['transaction'];

        $predialTransaction = PredialTransaction::where('uuid', $transaction['reference'])->first();

        if ($predialTransaction === null) {
            Log::error('Transaction not found: ' . print_r($webhook_data, true));
            abort(404, 'Transaction not found');
        }

        if ($webhook_data['event'] !== 'transaction.updated') {
            Log::error('Invalid event: ' . $predialTransaction->uuid);
            abort(400, 'Invalid event');
        }

        if ($webhook_data['environment'] === 'prod') {
            Log::error('Invalid environment: ' . $predialTransaction->uuid);
            abort(400, 'Invalid environment');
        }

        $events_secret = tenant()->wompi_events_secret_local;

        $incoming_checksum = $webhook_data['signature']['checksum'];
        $properties = array_map(fn ($x) => explode('.', $x), $webhook_data['signature']['properties']);

        foreach ($properties as $property) {
            $value = $webhook_data['data'];
            foreach ($property as $key) {
                $value = $value[$key];
            }
            $checksum_properties[] = $value;
        }

        $checksum = implode($checksum_properties)
            . $webhook_data['timestamp']
            . $events_secret;

        if (! hash_equals(hash('sha256', $checksum), $incoming_checksum)) {
            Log::error('Invalid signature: ' . $predialTransaction->uuid);
            abort(403, 'Invalid signature');
        }

        $predialTransaction->data_webhook = $webhook_data;

        if ($transaction['status'] === 'APPROVED') {
            if ($predialTransaction->status === 'success') {
                Log::warning('Duplicate approved event: ' . $predialTransaction->uuid);
            }

            Log::info('Sandbox Transaction approved: ' . $predialTransaction->uuid);

            $predialTransaction->status = 'success';
        } else if ($transaction['status'] === 'PENDING') {
            Log::warning('Sandbox Transaction pending: ' . $predialTransaction->uuid);

            $predialTransaction->status = 'pending';
        } else {
            Log::error('Sandbox Transaction failed: ' . $predialTransaction->uuid);

            $predialTransaction->status = 'failed';
        }

        $predialTransaction->save();

        return response()->noContent(200);
    }
}
