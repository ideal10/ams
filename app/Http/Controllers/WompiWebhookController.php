<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WompiWebhookController extends Controller
{

    public function handleWebhook(Request $request)
    {
        $data = $request->all();
        dd($data);
        if (isset($data['id'])) {
            $transactionId = $data['id'];
            $transaction = $this->getTransactionDetails($transactionId);
            dd($transaction);
            if ($transaction) {
                // Procesar la información de la transacción
                $transactionStatus = $transaction['status'];
                $transactionReference = $transaction['reference'];

                // Actualizar el estado de la transacción en la base de datos
                // Transaction::where('reference', $transactionReference)->update(['status' => $transactionStatus]);

                Log::info('Transaction details', $transaction);
            }
        }

        return response()->json(['status' => 'success']);
    }

    private function getTransactionDetails($transactionId)
    {
        $response = Http::get("https://sandbox.wompi.co/v1/transactions/{$transactionId}");

        if ($response->successful()) {
            return $response->json()['data'];
        }

        return null;
    }

}
