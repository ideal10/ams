<?php

namespace App\Http\Controllers\Tesoreria;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tesoreria\CreatePredialTransactionRequest;
use App\Models\Tesoreria\PredialTransaction;

class WompiController extends Controller
{
    public function createTransaction(CreatePredialTransactionRequest $request)
    {
        $public_key = env('WOMPI_ENV', env('APP_ENV', 'local')) === 'production'
            ? tenant()->wompi_public_key
            : tenant()->wompi_public_key_local;

        $integrity_secret = env('WOMPI_ENV', env('APP_ENV', 'local')) === 'production'
            ? tenant()->wompi_integrity_secret
            : tenant()->wompi_integrity_secret_local;

        $predial_transaction = PredialTransaction::create(array_merge($request->validated(), [
            'payment_provider' => 'wompi'
        ]));

        $integrity_signature =
            $predial_transaction->uuid .
            ($predial_transaction->amount * 100) .
            'COP' .
            $integrity_secret;

        $sha_integrity_signature = hash('sha256', $integrity_signature);

        $transaction_data = [
            'currency' => 'COP',
            'amountInCents' => ($predial_transaction->amount * 100),
            'reference' => $predial_transaction->uuid,
            'publicKey' => $public_key,
            'signature' => ['integrity' => $sha_integrity_signature],
            'redirectUrl' => route('public.wompi.review', $predial_transaction),
        ];

        $predial_transaction->data_transaction = $transaction_data;
        $predial_transaction->save();

        return response()->json($transaction_data);
    }

    public function reviewPayment(PredialTransaction $transaction)
    {
        return inertia('Public/Wompi/Review', ['transaccion' => $transaction->toArray(), 'data' => $transaction->data_webhook]);
    }
}
