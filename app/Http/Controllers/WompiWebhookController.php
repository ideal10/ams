<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class WompiWebhookController extends Controller
{

    public function handleWebhook(Request $request)
    {
        // Capturar la información del webhook
        $data = $request->all();

        dd($data);
        // Procesar la información recibida según sea necesario
        // Validar y actualizar el estado de la transacción en tu base de datos

        return response()->json(['status' => 'success']);
    }

}
