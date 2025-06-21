<?php

namespace App\Organization\Http\Controllers\Tesoreria;

use App\Organization\Models\Tesoreria\Estatuto;
use App\Organization\Models\Tesoreria\FacturaPredial;
use App\Organization\Models\Tesoreria\Transaccion;
use App\Organization\Models\Tesoreria\Tesoreciboelectronico;
use App\Organization\Models\Tesoreria\Tesoreciboelectronico_det;
use App\Organization\Http\Controllers\Tesoreria\NuveiController;
use App\Http\Controllers\Controller;
use App\Organization\Models\Tesoreria\PredialTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class NuveiWebhookController extends Controller
{
    protected $nuveiController;

    public function __construct(NuveiController $nuveiController) {
        $this->nuveiController = $nuveiController;
    }

    public function transferenciaAprovada($transaction, $user_id){
        // declarar un json

        $tesoliquidapredial = DB::table('tesoliquidapredial')
            ->where('idpredial', $transaction['transaction']['order_description'])
            ->first();


        $tesoliquidapredial_det = DB::table('tesoliquidapredial_det')
            ->where('idpredial', $transaction['transaction']['order_description'])
            ->get();

        $tesoreciboelectronico =Tesoreciboelectronico::create([
            'data' => json_encode($transaction),
            'ip' => request()->ip(),
            'factura_id' => intval($transaction['transaction']['order_description']),
            'cuentabanco' => '123456789',
            'total' => $transaction['transaction']['amount'],
            'estado' => $transaction['transaction']['status'] == 1 ? 'S' : 'N',
            'descripcion' => '',
            'tercero' => $tesoliquidapredial->tercero,
            'user_id' => $user_id
        ]);

        DB::table('comprobante_cab')->insert([
            'numerotipo' => $tesoreciboelectronico->id,
            'tipo_comp' => '90',
            'fecha' => Carbon::now()->format('Y-m-d'),
            'concepto' => 'Liquidacion de Predial - Pago Nuvei',
            'total' => $transaction['transaction']['amount'],
            'total_debito' => $transaction['transaction']['amount'],
            'total_credito' => $transaction['transaction']['amount'],
            'diferencia' => 0,
            'estado' => 1
        ]);

        $parametrosTributario = Estatuto::where('id', Estatuto::max('id'))->first()->toArray();

        $strCuentaBanco = tenant()->cuentaBanco;

        if (empty($strCuentaBanco)) {
            throw new \Exception('No se ha configurado cuentaBanco en el tenant: ' . tenant()->id);
        }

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
            $descuentoIntereses = DB::table('tesoliquidapredial_desc')
                                        ->where('id_predial', $transaction['transaction']['order_description'])
                                        ->where('vigencia', $value->vigliquidada)
                                        ->first();

            $max_vigencia_ing= DB::table('tesoingresos_predial_det')
                            ->max('vigencia');

            $tesoIngresosPredialDet = DB::table('tesoingresos_predial_det')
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

                        $arrCuentasContables = $this->selectCuentasContables($valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            if($valueCuentasContables->debito === 'S' && $valCredito > 0){
                                //Crédito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalle,0, $valCredito);
                                //Débito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $strCuentaBanco, $tesoliquidapredial->tercero,$strDetalle, $valDebito,0);
                            }
                        }
                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }

                    break;
                    //ingreso sobretasa ambiental
                    case '24': case '25':
                        $valCredito = $value->medioambiente;
                        $valDebito = $value->medioambiente;
                        $valPpto = $value->medioambiente;
                        $strDetalle = 'Ingreso sobretasa ambiental '.$value->vigliquidada;
                        $strDetalleRec = 'Reconocimiento de Ingreso Sobretasa Ambiental '.$value->vigliquidada;

                        $arrCuentasContables = $this->selectCuentasContables($valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            $inicioCuenta = substr($valueCuentasContables->cuenta, 0, 1);
                            if($inicioCuenta == '2'){
                                if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                    //Crédito
                                    $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalle,0, $valCredito);
                                    //Débito
                                    $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $strCuentaBanco, $tesoliquidapredial->tercero,$strDetalle, $valDebito,0);
                                }
                            }else{
                                if( $valCredito > 0){
                                    if($valueCuentasContables->credito === 'S'){
                                        //Crédito
                                        $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalleRec,0, $valCredito);
                                    }else{
                                        //Debito
                                        $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalleRec,$valDebito, 0);
                                        //Crédito
                                        $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalle, 0, $valCredito);

                                        //Débito
                                        $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $strCuentaBanco, $tesoliquidapredial->tercero,$strDetalle, $valDebito,0);
                                    }
                                }
                            }
                        }

                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }

                        break;
                    //Ingreso sobretasa bomberil
                    case '26': case '27':
                        $valCredito = $value->bomberil;
                        $valDebito = $value->bomberil;
                        $valPpto = $value->bomberil;
                        $strDetalle = 'Ingreso sobretasa Bomberil '.$value->vigliquidada;
                        $strDetalleRec = 'Reconocimiento de Ingreso Sobretasa Bomberil '.$value->vigliquidada;

                        $arrCuentasContables = $this->selectCuentasContables($valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                //Crédito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalleRec,0, $valCredito);
                            }else{
                                //Debito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalleRec,$valDebito, 0);
                                //Crédito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalle, 0, $valCredito);

                                //Débito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $strCuentaBanco, $tesoliquidapredial->tercero,$strDetalle, $valDebito,0);
                            }
                        }

                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }

                        break;
                    //Descuento por pronto pago
                    case '31':
                        $valDebito = $value->descuentos;
                        $valPpto = 0;
                        $strDetalle = 'Descuento Pronto Pago Predial '.$value->vigliquidada;
                        $arrCuentasContables = $this->selectCuentasContables($valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            if($valueCuentasContables->credito === 'S' && $valDebito > 0){
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalle, $valDebito, 0);
                            }
                        }

                        break;
                    //intereses predial
                    case '28':
                        $valCredito = $value->intpredial - ($descuentoIntereses->descuentointpredial ?? 0);
                        $valDebito = $value->intpredial - ($descuentoIntereses->descuentointpredial ?? 0);
                        $valPpto = $value->intpredial - ($descuentoIntereses->descuentointpredial ?? 0);
                        $strDetalle = 'Intereses Predial '.$value->vigliquidada;
                        $strDetalleRec = 'Reconocimiento Intereses Predial '.$value->vigliquidada;

                        $arrCuentasContables = $this->selectCuentasContables($valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                //Crédito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalleRec,0, $valCredito);
                            }else{
                                //Debito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalleRec,$valDebito, 0);
                                //Crédito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalle, 0, $valCredito);

                                //Débito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $strCuentaBanco, $tesoliquidapredial->tercero,$strDetalle, $valDebito,0);
                            }
                        }

                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }

                        break;
                    //Intereses sobretasa bomberil
                    case '30':
                        $valCredito = $value->intbomb - ($descuentoIntereses->descuentointbomberil ?? 0);
                        $valDebito = $value->intbomb - ($descuentoIntereses->descuentointbomberil ?? 0);
                        $valPpto = $value->intbomb - ($descuentoIntereses->descuentointbomberil ?? 0);
                        $strDetalle = 'Intereses sobretasa bomberil '.$value->vigliquidada;
                        $strDetalleRec = 'Reconocimiento Intereses sobretasa bomberil '.$value->vigliquidada;

                        $arrCuentasContables = $this->selectCuentasContables($valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                //Crédito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalleRec,0, $valCredito);
                            }else{
                                //Debito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalleRec,$valDebito, 0);
                                //Crédito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalle, 0, $valCredito);

                                //Débito
                                $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $strCuentaBanco, $tesoliquidapredial->tercero,$strDetalle, $valDebito,0);
                            }
                        }

                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }

                        break;
                    //Intereses sobretasa ambiental
                    case '29':
                        $valCredito = $value->intmedioambiente - ($descuentoIntereses?->descuentointambiental ?? 0);
                        $valDebito = $value->intmedioambiente - ($descuentoIntereses?->descuentointambiental ?? 0);
                        $valPpto = $value->intmedioambiente - ($descuentoIntereses?->descuentointambiental ?? 0);
                        $strDetalle = 'Intereses sobretasa ambiental '.$value->vigliquidada;
                        $strDetalleRec = 'Reconocimiento Intereses sobretasa ambiental '.$value->vigliquidada;

                        $arrCuentasContables = $this->selectCuentasContables($valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            $inicioCuenta = substr($valueCuentasContables->cuenta, 0, 1);
                            if($inicioCuenta == '2'){
                                if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                    //Crédito
                                    $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalle,0, $valCredito);
                                    //Débito
                                    $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $strCuentaBanco, $tesoliquidapredial->tercero,$strDetalle, $valDebito,0);
                                }
                            }else{
                                if( $valCredito > 0){
                                    if($valueCuentasContables->credito === 'S'){
                                        //Crédito
                                        $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalleRec,0, $valCredito);
                                    }else{
                                        //Debito
                                        $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalleRec,$valDebito, 0);
                                        //Crédito
                                        $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalle, 0, $valCredito);

                                        //Débito
                                        $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $strCuentaBanco, $tesoliquidapredial->tercero,$strDetalle, $valDebito,0);
                                    }
                                }
                            }
                        }
                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }

                        break;
                    //Alumbrado publico
                    case '34':
                        $valCredito = $descuentoIntereses->val_alumbrado ?? 0;
                        $valDebito = $descuentoIntereses->val_alumbrado ?? 0;
                        $valPpto = $descuentoIntereses->val_alumbrado ?? 0;
                        $strDetalle = 'Ingreso Impuesto sobre el Servicio de Alumbrado Publico '.$value->vigliquidada;
                        $strDetalleRec = 'Reconocimiento Ingreso Impuesto sobre el Servicio de Alumbrado Publico '.$value->vigliquidada;

                        $arrCuentasContables = $this->selectCuentasContables($valueConceptos->concepto);

                        foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                            if ($valCredito > 0){
                                if($valueCuentasContables->credito === 'S'){
                                    //Crédito
                                    $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalleRec,0, $valCredito);
                                }else{
                                    //Debito
                                    $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalleRec,$valDebito, 0);
                                    //Crédito
                                    $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $valueCuentasContables->cuenta, $tesoliquidapredial->tercero,$strDetalle, 0, $valCredito);

                                    //Débito
                                    $this->insertContabilidadCajaDet($tesoreciboelectronico->id, $strCuentaBanco, $tesoliquidapredial->tercero,$strDetalle, $valDebito,0);
                                }
                            }
                        }
                        if($valPpto > 0 && $valueConceptos->cuentapres){
                            $this->insertPresupuesto($valueConceptos->cuentapres, $tesoreciboelectronico->id, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                        }
                        break;
                    default:
                        break;

                }
            }
        }
    }

    public function insertPresupuesto($cuenta, $idRecibo, $valor, $vigencia, $ingreso, $fuente){

        DB::table('pptopagoselectronicos')->insert([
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

    public function insertContabilidadCajaDet($idRecibo,$cuenta,$tercero,$detalle,$debito,$credito){
        DB::table('comprobante_det')->insert([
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

    public function selectCuentasContables($concepto){

        $cuentasContables = DB::table('conceptoscontables_det')
                                ->where('codigo', $concepto)
                                ->where('estado', 'S')
                                ->where('modulo', '4')
                                ->where('tipo', 'PR')
                                ->where('fechainicial', DB::table('conceptoscontables_det')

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
        Log::warning('Nuvei webhook received');

        $data = $request->all();

        if (! $request->has('transaction') || ! $request->has('transaction.dev_reference')) {
            throw new \Exception('Malformed request, missing transaction data');
        }

        // Check stoken

        $recv_stoken = $data['transaction']['stoken'];

        $api_key = tenant()->nuvei_api_key;
        $api_login = tenant()->nuvei_api_login;

        $gen_stoken =
            $data['transaction']['id'] . '_' .
            $api_login . '_' . // App code
            $data['user']['id'] . '_' .
            $api_key; // App key

        if ($recv_stoken !== md5($gen_stoken)) {
            Log::warning('Invalid stoken: ' . $recv_stoken . ' != ' . $gen_stoken . ' (' . $gen_stoken . ')');
        }

        $predial_transaction = PredialTransaction::find($data['transaction']['dev_reference']);

        if ($predial_transaction !== null) {
            // Procesar la información de la transacción
            if ($data['transaction']['status'] == 1) {
                $predial_transaction->update([
                    'status' => 'success',
                    'data_webhook' => $data
                ]);

                $predial_transaction->facturaPredial->pay();

                Log::warning('FacturaPredial paid');

                $this->transferenciaAprovada($data, $request->user()->id);

                Log::warning('Transferencia aprovada');
            }
            //$transactionReference = $transaction['reference'];

            // Actualizar el estado de la transacción en la base de datos
            // Transaction::where('reference', $transactionReference)->update(['status' => $transactionStatus]);

            //Log::info('Transaction details', $transaccion);
        }

        return response()->json(['status' => 'success']);
    }
}
