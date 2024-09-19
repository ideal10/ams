<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

use Illuminate\Support\Facades\DB;

use App\Models\Tesoreciboelectronico;
use App\Models\Tesoreciboelectronico_det;
use Carbon\Carbon;

class WompiWebhookController extends Controller
{
    public function handleWebHook2(){
        // declarar un json
        $transaction = [
            "id" => "197604-1726113424-74367",
            "created_at" => "2024-09-12T03:57:04.851Z",
            "finalized_at" => "2024-09-12T03:57:05.598Z",
            "amount_in_cents" => 15340700,
            "reference" => "3136",
            "currency" => "COP",
            "payment_method_type" => "PSE",
            "payment_method" => [
                "type" => "PSE",
                "extra" => [
                    "ticket_id" => "197604172611342474367",
                    "is_three_ds" => false,
                    "return_code" => "SUCCESS",
                    "request_date" => "2024-09-12",
                    "async_payment_url" => "https://api-sandbox.wompi.co/v1/pse/redirect?ticket_id=197604172611342474367",
                    "traceability_code" => "SANDBOX-Egmvl01Vdx-OK",
                    "transaction_cycle" => "1",
                    "transaction_state" => null,
                    "external_identifier" => "SANDBOX-Egmvl01Vdx-OK",
                    "bank_processing_date" => "2024-09-12"
                ],
                "user_type" => 0,
                "user_legal_id" => "232211",
                "user_legal_id_type" => "CC",
                "payment_description" => "Pago a Municipio de cubarral, ref: 3136",
                "financial_institution_code" => "1"
            ],
            "payment_link_id" => null,
            "redirect_url" => "https://ams.ideal-10.com/cubarral/pago_confirmado",
            "status" => "APPROVED",
            "status_message" => null,
            "merchant" => [
                "id" => 97604,
                "name" => "Municipio de cubarral",
                "legal_name" => "Municipio de cubarral",
                "contact_name" => "Luz Omaira Murillo Hernandez",
                "phone_number" => "+573103026889",
                "logo_url" => null,
                "legal_id_type" => "NIT",
                "email" => "sechacienda@cubarral-meta.gov.co",
                "legal_id" => "892000812-0",
                "public_key" => "pub_test_ajCperbP65pBczAByewCGoxPJsijvqGK"
            ],
            "taxes" => [],
            "tip_in_cents" => null
        ];

        $tesoliquidapredial = DB::table('tesoliquidapredial')
                                    ->where('idpredial', $transaction['reference'])
                                    ->first();


        $tesoliquidapredial_det = DB::table('tesoliquidapredial_det')
                                    ->where('idpredial', $transaction['reference'])
                                    ->get();

        $tesoreciboelectronico =Tesoreciboelectronico::create([
                                    'data' => json_encode($transaction),
                                    'ip' => request()->ip(),
                                    'factura_id' => intval($transaction['reference']),
                                    'cuentabanco' => '123456789',
                                    'total' => $transaction['amount_in_cents']/100,
                                    'estado' => $transaction['status'] == 'APPROVED' ? 'S' : 'N',
                                    'descripcion' => $transaction['payment_method']['payment_description'],
                                    'tercero' => $transaction['payment_method']['user_legal_id'],
                                    'user_id' => auth()->id() ?? null
                                ]);

        foreach ($tesoliquidapredial_det as $key => $value) {

            $vigenciaAcutal = Carbon::now()->format('Y');
            if($value->vigliquidada === $vigenciaAcutal){
                $codigo_ingreso = substr($tesoliquidapredial->codigocatastral, 0, 2) === '00' ? '03' : '01';
            }else {
                $codigo_ingreso = substr($tesoliquidapredial->codigocatastral, 0, 2) === '00' ? '04' : '02';
            }

            $tesoreciboelectronico_det = Tesoreciboelectronico_det::create([
                'tesoreciboelectronico_id' => $tesoreciboelectronico->id,
                'codigo_ingreso' => $codigo_ingreso,
                'vigencia' => $value->vigliquidada,
                'valor' => $value->totaliquidavig
            ]);

            $max_vigencia_ing= DB::table('tesoingresos_predial_det')
                            ->max('vigencia');

            $tesoIngresosPredialDet = DB::table('tesoingresos_predial_det')
                            ->where('vigencia', $max_vigencia_ing)
                            ->where('codigo', $codigo_ingreso)->get();

            dd($tesoIngresosPredialDet);
        }

        dd($transaction['reference']);
    }

    public function handleWebhook(Request $request)
    {
        $data = $request->all();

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
