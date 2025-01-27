<?php

namespace App\Http\Controllers\Tesoreria;

use App\Http\Controllers\Controller;
use App\Models\Tesoreria\Estatuto;
use App\Models\Tesoreria\PredialTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use App\Models\Tesoreria\Tesoreciboelectronico;
use App\Models\Tesoreria\Tesoreciboelectronico_det;

class WompiWebhookController extends Controller
{
    public function transferenciaAprovada($DB, $transaction, $user_id) {
        // declarar un json


        $tesoliquidapredial = $DB->table('tesoliquidapredial')
                                    ->where('idpredial', $transaction['reference'])
                                    ->first();


        $tesoliquidapredial_det = $DB->table('tesoliquidapredial_det')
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
                                    'user_id' => $user_id
                                ]);

        $DB->table('comprobante_cab')->insert([
            'numerotipo' => $tesoreciboelectronico->id,
            'tipo_comp' => '90',
            'fecha' => Carbon::now()->format('Y-m-d'),
            'concepto' => $transaction['payment_method']['payment_description'],
            'total' => $transaction['amount_in_cents']/100,
            'total_debito' => $transaction['amount_in_cents']/100,
            'total_credito' => $transaction['amount_in_cents']/100,
            'diferencia' => 0,
            'estado' => 1
        ]);

        $parametrosTributario = Estatuto::where('id', Estatuto::max('id'))->first()->toArray();

        $strCuentaBanco = tenant()->cuentaBanco;

        foreach ($tesoliquidapredial_det as $key => $value) {

            $vigenciaAcutal = Carbon::now()->format('Y');
            if($value->vigliquidada === $vigenciaAcutal){
                $codigo_ingreso = substr($tesoliquidapredial->codigocatastral, 0, 2) === '00' ? '03' : '01';
            }else {
                $codigo_ingreso = substr($tesoliquidapredial->codigocatastral, 0, 2) === '00' ? '04' : '02';
            }

            Tesoreciboelectronico_det::create([
                'tesoreciboelectronico_id' => $tesoreciboelectronico->id,
                'codigo_ingreso' => $codigo_ingreso,
                'vigencia' => $value->vigliquidada,
                'valor' => $value->totaliquidavig
            ]);

            //buscar los descuentos a intereses y el cobro de alumbrado publico
            $descuentoIntereses = $DB->table('tesoliquidapredial_desc')
                                        ->where('id_predial', $transaction['reference'])
                                        ->where('vigencia', $value->vigliquidada)
                                        ->first();

            $max_vigencia_ing= $DB->table('tesoingresos_predial_det')
                            ->max('vigencia');

            $tesoIngresosPredialDet = $DB->table('tesoingresos_predial_det')
                            ->where('vigencia', $max_vigencia_ing)
                            ->where('codigo', $codigo_ingreso)->get();
            foreach ($tesoIngresosPredialDet as $key => $valueConceptos) {
                switch ($valueConceptos->concepto) {
                    //Impuesto predial
                    case '20': case '21': case '22': case '23':
                        $valCredito = $value->predial+$value->descuentos;
                        $valDebito = $value->predial;
                        $strDetalle = $valueConceptos->concepto == "21" || $valueConceptos->concepto == "20" ? 'Ingreso Impuesto Predial Vigente ' : 'Ingreso Impuesto Predial Otras Vigencias ';
                        $strDetalle .= $value->vigliquidada;

                        $valPpto = $parametrosTributario['ambiental'] ? $valCredito - $value->medioambiente : $valCredito;

                        $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            if($valueCuentasContables->debito === 'S' && $valCredito > 0){
                                //Crédito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalle,0, $valCredito);
                                //Débito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $strCuentaBanco, $transaction['payment_method']['user_legal_id'],$strDetalle, $valDebito,0);
                            }
                        }
                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }

                    break;
                    //ingreso sobretasa ambiental
                    case '24': case '25':
                        $valCredito = $value->medioambiente;
                        $valDebito = $value->medioambiente;
                        $valPpto = $value->medioambiente;
                        $strDetalle = 'Ingreso sobretasa ambiental '.$value->vigliquidada;
                        $strDetalleRec = 'Reconocimiento de Ingreso Sobretasa Ambiental '.$value->vigliquidada;

                        $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            $inicioCuenta = substr($valueCuentasContables->cuenta, 0, 1);
                            if($inicioCuenta == '2'){
                                if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                    //Crédito
                                    $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalle,0, $valCredito);
                                    //Débito
                                    $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $strCuentaBanco, $transaction['payment_method']['user_legal_id'],$strDetalle, $valDebito,0);
                                }
                            }else{
                                if( $valCredito > 0){
                                    if($valueCuentasContables->credito === 'S'){
                                        //Crédito
                                        $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalleRec,0, $valCredito);
                                    }else{
                                        //Debito
                                        $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalleRec,$valDebito, 0);
                                        //Crédito
                                        $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalle, 0, $valCredito);

                                        //Débito
                                        $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $strCuentaBanco, $transaction['payment_method']['user_legal_id'],$strDetalle, $valDebito,0);
                                    }
                                }
                            }
                        }

                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }

                        break;
                    //Ingreso sobretasa bomberil
                    case '26': case '27':
                        $valCredito = $value->bomberil;
                        $valDebito = $value->bomberil;
                        $valPpto = $value->bomberil;
                        $strDetalle = 'Ingreso sobretasa Bomberil '.$value->vigliquidada;
                        $strDetalleRec = 'Reconocimiento de Ingreso Sobretasa Bomberil '.$value->vigliquidada;

                        $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                //Crédito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalleRec,0, $valCredito);
                            }else{
                                //Debito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalleRec,$valDebito, 0);
                                //Crédito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalle, 0, $valCredito);

                                //Débito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $strCuentaBanco, $transaction['payment_method']['user_legal_id'],$strDetalle, $valDebito,0);
                            }
                        }

                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }

                        break;
                    //Descuento por pronto pago
                    case '31':
                        $valDebito = $value->descuentos;
                        $valPpto = 0;
                        $strDetalle = 'Descuento Pronto Pago Predial '.$value->vigliquidada;
                        $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            if($valueCuentasContables->credito === 'S' && $valDebito > 0){
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalle, $valDebito, 0);
                            }
                        }

                        break;
                    //intereses predial
                    case '28':
                        $valCredito = $value->intpredial - $descuentoIntereses->descuentointpredial;
                        $valDebito = $value->intpredial - $descuentoIntereses->descuentointpredial;
                        $valPpto = $value->intpredial - $descuentoIntereses->descuentointpredial;
                        $strDetalle = 'Intereses Predial '.$value->vigliquidada;
                        $strDetalleRec = 'Reconocimiento Intereses Predial '.$value->vigliquidada;

                        $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                //Crédito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalleRec,0, $valCredito);
                            }else{
                                //Debito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalleRec,$valDebito, 0);
                                //Crédito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalle, 0, $valCredito);

                                //Débito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $strCuentaBanco, $transaction['payment_method']['user_legal_id'],$strDetalle, $valDebito,0);
                            }
                        }

                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }

                        break;
                    //Intereses sobretasa bomberil
                    case '30':
                        $valCredito = $value->intbomb - $descuentoIntereses->descuentointbomberil;
                        $valDebito = $value->intbomb - $descuentoIntereses->descuentointbomberil;
                        $valPpto = $value->intbomb - $descuentoIntereses->descuentointbomberil;
                        $strDetalle = 'Intereses sobretasa bomberil '.$value->vigliquidada;
                        $strDetalleRec = 'Reconocimiento Intereses sobretasa bomberil '.$value->vigliquidada;

                        $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                //Crédito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalleRec,0, $valCredito);
                            }else{
                                //Debito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalleRec,$valDebito, 0);
                                //Crédito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalle, 0, $valCredito);

                                //Débito
                                $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $strCuentaBanco, $transaction['payment_method']['user_legal_id'],$strDetalle, $valDebito,0);
                            }
                        }

                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }

                        break;
                    //Intereses sobretasa ambiental
                    case '29':
                        $valCredito = $value->intmedioambiente - $descuentoIntereses->descuentointambiental;
                        $valDebito = $value->intmedioambiente - $descuentoIntereses->descuentointambiental;
                        $valPpto = $value->intmedioambiente - $descuentoIntereses->descuentointambiental;
                        $strDetalle = 'Intereses sobretasa ambiental '.$value->vigliquidada;
                        $strDetalleRec = 'Reconocimiento Intereses sobretasa ambiental '.$value->vigliquidada;

                        $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            $inicioCuenta = substr($valueCuentasContables->cuenta, 0, 1);
                            if($inicioCuenta == '2'){
                                if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                    //Crédito
                                    $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalle,0, $valCredito);
                                    //Débito
                                    $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $strCuentaBanco, $transaction['payment_method']['user_legal_id'],$strDetalle, $valDebito,0);
                                }
                            }else{
                                if( $valCredito > 0){
                                    if($valueCuentasContables->credito === 'S'){
                                        //Crédito
                                        $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalleRec,0, $valCredito);
                                    }else{
                                        //Debito
                                        $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalleRec,$valDebito, 0);
                                        //Crédito
                                        $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalle, 0, $valCredito);

                                        //Débito
                                        $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $strCuentaBanco, $transaction['payment_method']['user_legal_id'],$strDetalle, $valDebito,0);
                                    }
                                }
                            }
                        }
                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }

                        break;
                    //Alumbrado publico
                    case '34':
                        $valCredito = $descuentoIntereses->val_alumbrado;
                        $valDebito = $descuentoIntereses->val_alumbrado;
                        $valPpto = $descuentoIntereses->val_alumbrado;
                        $strDetalle = 'Ingreso Impuesto sobre el Servicio de Alumbrado Publico '.$value->vigliquidada;
                        $strDetalleRec = 'Reconocimiento Ingreso Impuesto sobre el Servicio de Alumbrado Publico '.$value->vigliquidada;

                        $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            if ($valCredito > 0){
                                if($valueCuentasContables->credito === 'S'){
                                    //Crédito
                                    $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalleRec,0, $valCredito);
                                }else{
                                    //Debito
                                    $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalleRec,$valDebito, 0);
                                    //Crédito
                                    $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $valueCuentasContables->cuenta, $transaction['payment_method']['user_legal_id'],$strDetalle, 0, $valCredito);

                                    //Débito
                                    $this->insertContabilidadCajaDet($DB, $tesoreciboelectronico->id, $strCuentaBanco, $transaction['payment_method']['user_legal_id'],$strDetalle, $valDebito,0);
                                }
                            }
                        }
                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }
                        break;
                    default:
                        break;

                }
            }
        }
    }

    public function insertPresupuesto($DB, $cuenta, $idRecibo, $valor, $vigencia, $ingreso, $fuente){

        $DB->table('pptopagoselectronicos')->insert([
            'cuenta' => $cuenta,
            'idrecibo' => $idRecibo,
            'valor' => $valor,
            'vigencia' => $vigencia,
            'tipo' => 'N',
            'ingreso' => $ingreso,
            'fuente' => $fuente,
            'seccion_presupuestal' => '16',
            'medio_pago' => 'CSF',
            'vigencia_gasto' => '1'
        ]);
    }

    public function insertContabilidadCajaDet($DB, $idRecibo,$cuenta,$tercero,$detalle,$debito,$credito){
        $DB->table('comprobante_det')->insert([
            'id_comp' => '90 '.$idRecibo,
            'cuenta' => $cuenta,
            'tercero' => $tercero,
            'centrocosto' => '01',
            'detalle' => $detalle,
            'cheque' => '',
            'valdebito' => $debito,
            'valcredito' => $credito,
            'estado' => '1',
            'vigencia' => Carbon::now()->format('Y'),
            'numacti' => 0,
            'cantarticulo' => 0,
            'bodega_ubicacion' => ' ',
            'cedula_catastral' => ' '
        ]);
    }

    public function selectCuentasContables($DB, $concepto){

        $cuentasContables = $DB->table('conceptoscontables_det')
                                ->where('codigo', $concepto)
                                ->where('estado', 'S')
                                ->where('modulo', '4')
                                ->where('tipo', 'PR')
                                ->where('fechainicial', $DB->table('conceptoscontables_det')

                                                                        ->where('codigo', $concepto)
                                                                        ->where('estado', 'S')
                                                                        ->where('modulo', '4')
                                                                        ->where('tipo', 'PR')
                                                                        ->max('fechainicial'))
                                ->get();
        return $cuentasContables->toArray();
    }

    public function handleWebhook(Request $request)
    {
        Log::warning(print_r($request->all(), true));

        $data = $request->all();
        //$transaction['id'] = $data['data']['id'];

        if (isset($data['id'])) {
            $transactionId = $data['id'];
            $transaction = $this->getTransactionDetails($transactionId);

            /* $transaction = [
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
            ]; */

            if ($transaction) {
                // Procesar la información de la transacción
                $transactionStatus = $transaction['status'];
                $transactionReference = $transaction['reference'];
                $predialTransaction = PredialTransaction::where('uuid', $transactionReference)->first();

                if ($transactionStatus === 'APPROVED') {
                    tenant()->usingFinancieroDB(function ($DB) use ($transaction, $request) {
                        $this->transferenciaAprovada($DB, $transaction, $request->user()?->id);
                    });
                    $predialTransaction->update(['status' => 'success', 'data_webhook' => $transaction]);
                } else if ($transactionStatus === 'PENDING') {
                    $predialTransaction->update(['status' => 'pending', 'data_webhook' => $transaction]);
                } else {
                    $predialTransaction->update(['status' => 'failed', 'data_webhook' => $transaction]);
                }
                //$transactionReference = $transaction['reference'];

                // Actualizar el estado de la transacción en la base de datos
                // Transaction::where('reference', $transactionReference)->update(['status' => $transactionStatus]);

                Log::info('Transaction details: ' . print_r($transaction, true));
            }
        }

        //return inertia('Public/ReviewPagoWompi', ['data' => $transaction]);
        //return redirect('/PagoConfirmado')->with('status', $transaction);

        return response()->json(['status' => 'success', 'data' => $transaction]);
    }

    private function getTransactionDetails($transactionId)
    {
        $baseUrl = env('WOMPI_ENV', env('APP_ENV', 'local')) === 'production'
            ? config('services.wompi.endpoint')
            : config('services.wompi.endpoint_local');

        $response = Http::get($baseUrl . '/transactions/' . $transactionId . '/');

        if ($response->successful()) {
            return $response->json()['data'];
        }

        return null;
    }

}
