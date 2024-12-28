<?php

namespace App\Http\Controllers\Tesoreria;

use App\Models\Tesoreria\Transaccion;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class WompiController extends Controller
{
    public function createTransaction(Request $request)
    {
        $data = $request->validate([
            'reference' => 'required',
            'amount_in_cents' => 'required',
        ]);

        $public_key = env('WOMPI_ENV', env('APP_ENV', 'local')) === 'production'
            ? tenant()->wompi_public_key
            : tenant()->wompi_public_key_local;

        $integrity_secret = env('WOMPI_ENV', env('APP_ENV', 'local')) === 'production'
            ? tenant()->wompi_integrity_secret
            : tenant()->wompi_integrity_secret_local;

        $integrity_signature =
            $data['reference'] .
            $data['amount_in_cents'] .
            'COP' .
            $integrity_secret;

        $sha_integrity_signature = hash('sha256', $integrity_signature);

        return response()->json([
            'currency' => 'COP',
            'amountInCents' => $data['amount_in_cents'],
            'reference' => $data['reference'],
            'publicKey' => $public_key,
            'signature' => ['integrity' => $sha_integrity_signature],
            'redirectUrl' => route('public.wompi.review'),
        ]);
    }

    public function reviewPayment(Request $request)
    {
        if (! $request->has('id')) {
            return response()->json([
                'error' => 'id is required'
            ], 400);
        }

        $data = $request->all();

        $transaccion = Transaccion::where('UUID', $data['id'])
            ->latest()
            ->first();

        return inertia('Public/Wompi/Review', ['transaccion' => $transaccion]);
    }
}
