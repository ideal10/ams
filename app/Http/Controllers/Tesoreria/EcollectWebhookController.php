<?php

namespace App\Http\Controllers\Tesoreria;

use App\Helpers\Tesoreria\PredialTransactionContabilidad;
use App\Models\Tesoreria\PredialTransaction;
use App\Models\Tesoreria\Estatuto;
use App\Models\Tesoreria\Tesoreciboelectronico;
use App\Models\Tesoreria\Tesoreciboelectronico_det;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EcollectWebhookController extends Controller
{
    private $DB = null;
    protected $ecollectController;

    public function __construct(EcollectController $ecollectController){
        $this->ecollectController = $ecollectController;

        if ($this->DB === null && tenant() !== null) {
            $this->DB = tenant()->financieroDB();
        }
    }

    public function __destruct()
    {
        if ($this->DB !== null) {
            tenant()->financieroDBClose();
        }
    }

    public function transferenciaAprovada($transaction, $factura_predial_id, $user_id) {
        // declarar un json

        $tesoliquidapredial = $this->DB->table('tesoliquidapredial')
            ->where('idpredial', $factura_predial_id)
            ->first();


        $tesoliquidapredial_det = $this->DB->table('tesoliquidapredial_det')
            ->where('idpredial', $factura_predial_id)
            ->get();

        $tesoreciboelectronico = Tesoreciboelectronico::create([
            'data' => json_encode($transaction),
            'ip' => request()->ip(),
            'factura_id' => $factura_predial_id,
            'cuentabanco' => '123456789',
            'total' => $transaction['TransValue'],
            'estado' => $transaction['ReturnCode'] == 'SUCCESS' ? 'S' : 'N',
            'descripcion' => $transaction['PaymentDesc'],
            'tercero' => $tesoliquidapredial->tercero,
            'user_id' => $user_id
        ]);

        $this->DB->table('comprobante_cab')->insert([
            'numerotipo' => $tesoreciboelectronico->id,
            'tipo_comp' => '90',
            'fecha' => Carbon::now()->format('Y-m-d'),
            'concepto' => 'Liquidacion de Predial - Pago Ecollect',
            'total' => $transaction['TransValue'],
            'total_debito' => $transaction['TransValue'],
            'total_credito' => $transaction['TransValue'],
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
            $descuentoIntereses = $this->DB->table('tesoliquidapredial_desc')
                                        ->where('id_predial', $factura_predial_id)
                                        ->where('vigencia', $value->vigliquidada)
                                        ->first();

            $max_vigencia_ing= $this->DB->table('tesoingresos_predial_det')
                            ->max('vigencia');

            $tesoIngresosPredialDet = $this->DB->table('tesoingresos_predial_det')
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

        $this->DB->table('pptopagoselectronicos')->insert([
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
        $this->DB->table('comprobante_det')->insert([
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

    public function selectCuentasContables($concepto) {
        $cuentasContables = $this->DB->table('conceptoscontables_det')
            ->where([
                'codigo' => $concepto,
                'estado' => 'S',
                'modulo' => '4',
                'tipo' => 'PR',
                'fechainicial' => $this->DB->table('conceptoscontables_det')
                    ->where([
                        'codigo' => $concepto,
                        'estado' => 'S',
                        'modulo' => '4',
                        'tipo' => 'PR'
                    ])
                    ->max('fechainicial')
            ])
            ->get();

        return $cuentasContables->toArray();
    }

    public static function getSessionToken()
    {
        $base_url = env('ECOLLECT_ENV', env('APP_ENV')) === 'production'
            ? config('services.ecollect.endpoint')
            : config('services.ecollect.endpoint_local');
        $api_key = tenant('ecollect_api_key');
        $entity_code = tenant('ecollect_entity_code');

        $response = Http::withoutVerifying()
            ->post($base_url . '/getSessionToken/', [
                'EntityCode' => $entity_code,
                'ApiKey' => $api_key,
            ]);

        if ($response->failed()) {
            throw new \Exception('Error obteniendo el SessionToken: ' . $response->body());
        }

        return $response->json()['SessionToken'];
    }

    /**
     * Obtiene la informacion de una transaccion especifica
     *
     * @param string $transactionId
     * @return mixed
     */
    public function getTransactionInformation(string $transactionId)
    {
        $base_url = env('ECOLLECT_ENV', env('APP_ENV')) === 'production'
            ? config('services.ecollect.endpoint')
            : config('services.ecollect.endpoint_local');
        $entity_code = tenant('ecollect_entity_code');

        $sessionToken = Static::getSessionToken();
        $response = Http::withoutVerifying()
            ->withHeaders(['Authorization' => 'Bearer ' . $sessionToken])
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

    public function handleReview(PredialTransaction $predialTransaction, Request $request)
    {
        if ($predialTransaction->status === 'success') {
            return inertia('Public/Ecollect/Review', ['data' => $predialTransaction->data_webhook]);
        }

        $tokenId = $predialTransaction->data_transaction['TicketId'];
        $transaction = $this->getTransactionInformation($tokenId);

        if (!array_key_exists('error', $transaction) && isset($transaction)) {
            // Procesar la información de la transacción
            if ($transaction['ReturnCode'] === 'SUCCESS') {
                switch ($transaction['TranState']) {
                    case 'OK':
                        $predialTransaction->facturaPredial->pay();
                        $this->transferenciaAprovada($transaction, $predialTransaction->facturaPredial->id, $request->user()?->id);
                        $predialTransaction->update(['status' => 'success', 'data_webhook' => $transaction]);
                        break;
                    case 'CREATED':
                    case 'BANK':
                    case 'CAPTURED':
                    case 'PENDING':
                        $predialTransaction->update(['status' => 'pending', 'data_webhook' => $transaction]);
                        break;
                    default:
                        Log::warning('Transaction status unknown: ' . $transaction['TranStatus']);
                    case 'FAILED':
                    case 'EXPIRED':
                    case 'NOT_AUTHORIZED':
                        $predialTransaction->update(['status' => 'failed', 'data_webhook' => $transaction]);
                        break;
                }
            } else {
                $predialTransaction->update(['status' => 'failed', 'data_webhook' => $transaction]);
            }

            Log::info('Transaction details', $transaction);
            return inertia('Public/Ecollect/Review', ['data' => $transaction]);
        } else {
            $predialTransaction->update(['status' => 'failed', 'data_webhook' => $transaction]);
            throw new \Exception('Error obteniendo información de la transacción'); // TODO: FIXME
        }
    }

    public function handleWebhook(Request $request)
    {
        $webhook_data = $request->validate([
            'TicketId' => ['required', 'string'],
            'TranState' => ['required', 'string'],
            'ReturnCode' => ['required', 'string'],
            'ReferenceArray' => ['required', 'array'],
        ]);

        $predialTransaction = PredialTransaction::where('uuid', $webhook_data['ReferenceArray'][1])->first();

        if ($predialTransaction->status === 'success') {
            return response()->noContent(200);
        }

        if (!isset($webhook_data) || array_key_exists('error', $webhook_data)) {
            $predialTransaction->status = 'pending';
            $predialTransaction->data_webhook = $webhook_data;
            $predialTransaction->save();

            abort(400, 'Error obteniendo información de la transacción');
        }

        if ($webhook_data['ReturnCode'] !== 'SUCCESS') {
            $predialTransaction->status = 'failed';
            $predialTransaction->data_webhook = $webhook_data;
            $predialTransaction->save();

            abort(400, 'Error en la transacción');
        }

        switch ($webhook_data['TranState']) {
            case 'OK':
                $predialTransaction->facturaPredial->pay();

                $predialContabilidad = new PredialTransactionContabilidad;
                $predialContabilidad->transferenciaAprovada($predialTransaction);

                $predialTransaction->status = 'success';
                $predialTransaction->data_webhook = $webhook_data;
                $predialTransaction->save();
                break;

            default:
                Log::warning('Transaction status unknown: ' . $webhook_data['TranState']);
            case 'CREATED':
            case 'BANK':
            case 'CAPTURED':
            case 'PENDING':
                $predialTransaction->status = 'pending';
                $predialTransaction->data_webhook = $webhook_data;
                $predialTransaction->save();
                break;

            case 'FAILED':
            case 'EXPIRED':
            case 'NOT_AUTHORIZED':
                $predialTransaction->status = 'failed';
                $predialTransaction->data_webhook = $webhook_data;
                $predialTransaction->save();
                break;
        }

        Log::info('ecollect webhook transaction details: ' . print_r($webhook_data, true));
    }
}
