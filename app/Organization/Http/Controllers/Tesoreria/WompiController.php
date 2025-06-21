<?php

namespace App\Organization\Http\Controllers\Tesoreria;

use App\Http\Controllers\Controller;
use App\Organization\Http\Requests\Tesoreria\CreatePredialTransactionRequest;
use App\Organization\Models\Tesoreria\PredialTransaction;
use Illuminate\Support\Str;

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

        $predialTransaction = new PredialTransaction;
        $predialTransaction->uuid = Str::uuid7();
        $predialTransaction->payment_provider = 'wompi';
        $predialTransaction->fill($request->safe()->except('extra_data'));
        $predialTransaction->amount = $predialTransaction->facturaPredial->data['totales']['liquidacion'];

        $integrity_signature =
            $predialTransaction->uuid .
            ($predialTransaction->amount * 100) .
            'COP' .
            $integrity_secret;

        $sha_integrity_signature = hash('sha256', $integrity_signature);

        $transaction_data = [
            'currency' => 'COP',
            'amountInCents' => ($predialTransaction->amount * 100),
            'reference' => $predialTransaction->uuid,
            'publicKey' => $public_key,
            'signature' => ['integrity' => $sha_integrity_signature],
            'redirectUrl' => route('public.wompi.review', $predialTransaction),
        ];

        $predialTransaction->data_transaction = $transaction_data;
        $predialTransaction->save();

        return response()->json($transaction_data);
    }

    public function reviewPayment(PredialTransaction $predialTransaction)
    {
        return inertia('Public/Wompi/Review', [
            'predialTransaction' => $predialTransaction->load('facturaPredial')->toArray()
        ]);
    }
}
