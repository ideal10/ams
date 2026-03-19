<?php

namespace App\Helpers\Tesoreria;

use App\Models\Tesoreria\PredialTransaction;
use Illuminate\Support\Carbon;

class PredialTransactionContabilidad
{
    public function transferenciaAprovada(PredialTransaction $predialTransaction, $now = null) {
        $now ??= now();

        $DB = tenant()->financieroDB();

        $DB->beginTransaction();

        try {
            $facturaPredial = $predialTransaction->facturaPredial;

            $tesoliquidapredial = $DB->table('tesoliquidapredial')
                ->where('idpredial', $facturaPredial->id)
                ->first();

            $tesoliquidapredial_dets = $DB->table('tesoliquidapredial_det')
                ->where('idpredial', $facturaPredial->id)
                ->get();

            $tesoReciboCajaMaxId = $DB->table('tesoreciboscaja')->max('id_recibos') + 1;

            $DB->table('comprobante_cab')->insert([
                'numerotipo' => $tesoReciboCajaMaxId,
                'tipo_comp' => '5',
                'fecha' => $now->format('Y-m-d'),
                'concepto' => 'Pago Electrónico Factura Predial #'. $facturaPredial->id . ', Pasarela: ' . $predialTransaction->payment_provider,
                'total' => $predialTransaction->amount,
                'total_debito' => $predialTransaction->amount,
                'total_credito' => $predialTransaction->amount,
                'diferencia' => 0,
                'estado' => 1
            ]);

            $strCuentaBanco = tenant('cuentaBanco');

            $DB->table('tesoreciboscaja')->insert([
                'id_recibos' => $tesoReciboCajaMaxId,
                'fecha' => $now->format('Y-m-d'),
                'vigencia' => $now->year,
                'id_recaudo' => $facturaPredial->id,
                'recaudado' => 'banco',
                'cuentabanco' => $strCuentaBanco,
                'valor' => $predialTransaction->amount,
                'estado' => 'S',
                'tipo' => 1,
                'descripcion' => 'Pago Electrónico Factura Predial #'. $facturaPredial->id . ', Pasarela: ' . $predialTransaction->payment_provider,
                'usuario' => 'Ecollect',
                'tipo_mov' => '101'
            ]);

            if (empty($strCuentaBanco)) {
                throw new \Exception('No se ha configurado la cuenta bancaria para realizar la contabilidad');
            }

            $documento_propietario = $facturaPredial->data['documento'];

            foreach ($tesoliquidapredial_dets as $tesoliquidapredial_det) {

                $estatutos = collect($facturaPredial->data['liquidacion']['vigencias'])
                    ->where('vigencia', $tesoliquidapredial_det->vigliquidada)
                    ->pluck('estatuto');
                $estatuto = $estatutos[0];

                if ($tesoliquidapredial_det->vigliquidada == $now->year) {
                    $codigo_ingreso = substr($tesoliquidapredial->codigocatastral, 0, 2) == '00' ? '03' : '01';
                } else {
                    $codigo_ingreso = substr($tesoliquidapredial->codigocatastral, 0, 2) == '00' ? '04' : '02';
                }

                //insert tesorecibocaja_det

                $DB->table('tesoreciboscaja_det')->insert([
                    'id_recibos' => $tesoReciboCajaMaxId,
                    'ingreso' => $codigo_ingreso,
                    'valor' => $tesoliquidapredial_det->totaliquidavig,
                    'estado' => 'S'
                ]);

                // buscar los descuentos a intereses y el cobro de alumbrado publico
                $descuentoIntereses = $DB->table('tesoliquidapredial_desc')
                    ->where('id_predial', $facturaPredial->id)
                    ->where('vigencia', $tesoliquidapredial_det->vigliquidada)
                    ->first();

                $max_vigencia_ing = $DB->table('tesoingresos_predial_det')->max('vigencia');

                $tesoIngresosPredialDet = $DB->table('tesoingresos_predial_det')
                    ->where('vigencia', $max_vigencia_ing)
                    ->where('codigo', $codigo_ingreso)
                    ->get();

                foreach ($tesoIngresosPredialDet as $valueConceptos) {
                    switch ($valueConceptos->concepto) {
                        //Impuesto predial
                        case '20': case '21': case '22': case '23':
                            $valCredito = $tesoliquidapredial_det->predial + $tesoliquidapredial_det->descuentos;
                            $valDebito = $tesoliquidapredial_det->predial;
                            $strDetalle = ($valueConceptos->concepto == '21' || $valueConceptos->concepto == '20') ? 'Ingreso Impuesto Predial Vigente ' : 'Ingreso Impuesto Predial Otras Vigencias ';
                            $strDetalle .= $tesoliquidapredial_det->vigliquidada;

                            $valPpto = $estatuto['ambiental'] ? $valDebito - $tesoliquidapredial_det->medioambiente : $valDebito;

                            $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                            foreach ($arrCuentasContables as $valueCuentasContables) {
                                if ($valueCuentasContables->debito === 'S' && $valCredito > 0) {
                                    //Crédito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario, $strDetalle, 0, $valCredito);
                                    //Débito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $strCuentaBanco, $documento_propietario, $strDetalle, $valDebito, 0);
                                }
                            }

                            if ($valPpto > 0 && $valueConceptos->cuentapres) {
                                $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoReciboCajaMaxId, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                            }

                            break;

                        //ingreso sobretasa ambiental
                        case '24': case '25':
                            $valCredito = $tesoliquidapredial_det->medioambiente;
                            $valDebito = $tesoliquidapredial_det->medioambiente;
                            $valPpto = $tesoliquidapredial_det->medioambiente;
                            $strDetalle = 'Ingreso sobretasa ambiental '.$tesoliquidapredial_det->vigliquidada;
                            $strDetalleRec = 'Reconocimiento de Ingreso Sobretasa Ambiental '.$tesoliquidapredial_det->vigliquidada;

                            $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                            foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                                $inicioCuenta = substr($valueCuentasContables->cuenta, 0, 1);
                                if($inicioCuenta == '2'){
                                    if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                        //Crédito
                                        $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalle,0, $valCredito);
                                        //Débito
                                        $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $strCuentaBanco, $documento_propietario,$strDetalle, $valDebito,0);
                                    }
                                }else{
                                    if( $valCredito > 0){
                                        if($valueCuentasContables->credito === 'S'){
                                            //Crédito
                                            $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalleRec,0, $valCredito);
                                        }else{
                                            //Debito
                                            $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalleRec,$valDebito, 0);
                                            //Crédito
                                            $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalle, 0, $valCredito);

                                            //Débito
                                            $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $strCuentaBanco, $documento_propietario,$strDetalle, $valDebito,0);
                                        }
                                    }
                                }
                            }

                            if($valPpto > 0 && $valueConceptos->cuentapres){
                                $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoReciboCajaMaxId, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                            }

                            break;

                        //Ingreso sobretasa bomberil
                        case '26': case '27':
                            $valCredito = $tesoliquidapredial_det->bomberil;
                            $valDebito = $tesoliquidapredial_det->bomberil;
                            $valPpto = $tesoliquidapredial_det->bomberil;
                            $strDetalle = 'Ingreso sobretasa Bomberil '.$tesoliquidapredial_det->vigliquidada;
                            $strDetalleRec = 'Reconocimiento de Ingreso Sobretasa Bomberil '.$tesoliquidapredial_det->vigliquidada;

                            $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                            foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                                if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                    //Crédito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalleRec,0, $valCredito);
                                }else{
                                    //Debito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalleRec,$valDebito, 0);
                                    //Crédito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalle, 0, $valCredito);

                                    //Débito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $strCuentaBanco, $documento_propietario,$strDetalle, $valDebito,0);
                                }
                            }

                            if($valPpto > 0 && $valueConceptos->cuentapres){
                                $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoReciboCajaMaxId, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                            }

                            break;

                        //Descuento por pronto pago
                        case '31':
                            $valDebito = $tesoliquidapredial_det->descuentos;
                            $valPpto = 0;
                            $strDetalle = 'Descuento Pronto Pago Predial '.$tesoliquidapredial_det->vigliquidada;
                            $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                            foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                                if($valueCuentasContables->credito === 'S' && $valDebito > 0){
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalle, $valDebito, 0);
                                }
                            }

                            break;

                        //intereses predial
                        case '28':
                            $valCredito = $tesoliquidapredial_det->intpredial - $descuentoIntereses->descuentointpredial;
                            $valDebito = $tesoliquidapredial_det->intpredial - $descuentoIntereses->descuentointpredial;
                            $valPpto = $tesoliquidapredial_det->intpredial - $descuentoIntereses->descuentointpredial;
                            $strDetalle = 'Intereses Predial '.$tesoliquidapredial_det->vigliquidada;
                            $strDetalleRec = 'Reconocimiento Intereses Predial '.$tesoliquidapredial_det->vigliquidada;

                            $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                            foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                                if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                    //Crédito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalleRec,0, $valCredito);
                                }else{
                                    //Debito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalleRec,$valDebito, 0);
                                    //Crédito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalle, 0, $valCredito);

                                    //Débito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $strCuentaBanco, $documento_propietario,$strDetalle, $valDebito,0);
                                }
                            }

                            if($valPpto > 0 && $valueConceptos->cuentapres){
                                $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoReciboCajaMaxId, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                            }

                            break;

                        //Intereses sobretasa bomberil
                        case '30':
                            $valCredito = $tesoliquidapredial_det->intbomb - $descuentoIntereses->descuentointbomberil;
                            $valDebito = $tesoliquidapredial_det->intbomb - $descuentoIntereses->descuentointbomberil;
                            $valPpto = $tesoliquidapredial_det->intbomb - $descuentoIntereses->descuentointbomberil;
                            $strDetalle = 'Intereses sobretasa bomberil '.$tesoliquidapredial_det->vigliquidada;
                            $strDetalleRec = 'Reconocimiento Intereses sobretasa bomberil '.$tesoliquidapredial_det->vigliquidada;

                            $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                            foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                                if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                    //Crédito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalleRec,0, $valCredito);
                                }else{
                                    //Debito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalleRec,$valDebito, 0);
                                    //Crédito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalle, 0, $valCredito);

                                    //Débito
                                    $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $strCuentaBanco, $documento_propietario,$strDetalle, $valDebito,0);
                                }
                            }

                            if($valPpto > 0 && $valueConceptos->cuentapres){
                                $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoReciboCajaMaxId, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                            }

                            break;

                        //Intereses sobretasa ambiental
                        case '29':
                            $valCredito = $tesoliquidapredial_det->intmedioambiente - $descuentoIntereses->descuentointambiental;
                            $valDebito = $tesoliquidapredial_det->intmedioambiente - $descuentoIntereses->descuentointambiental;
                            $valPpto = $tesoliquidapredial_det->intmedioambiente - $descuentoIntereses->descuentointambiental;
                            $strDetalle = 'Intereses sobretasa ambiental '.$tesoliquidapredial_det->vigliquidada;
                            $strDetalleRec = 'Reconocimiento Intereses sobretasa ambiental '.$tesoliquidapredial_det->vigliquidada;

                            $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                            foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                                $inicioCuenta = substr($valueCuentasContables->cuenta, 0, 1);
                                if($inicioCuenta == '2'){
                                    if($valueCuentasContables->credito === 'S' && $valCredito > 0){
                                        //Crédito
                                        $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalle,0, $valCredito);
                                        //Débito
                                        $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $strCuentaBanco, $documento_propietario,$strDetalle, $valDebito,0);
                                    }
                                }else{
                                    if( $valCredito > 0){
                                        if($valueCuentasContables->credito === 'S'){
                                            //Crédito
                                            $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalleRec,0, $valCredito);
                                        }else{
                                            //Debito
                                            $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalleRec,$valDebito, 0);
                                            //Crédito
                                            $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalle, 0, $valCredito);

                                            //Débito
                                            $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $strCuentaBanco, $documento_propietario,$strDetalle, $valDebito,0);
                                        }
                                    }
                                }
                            }
                            if($valPpto > 0 && $valueConceptos->cuentapres){
                                $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoReciboCajaMaxId, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                            }

                            break;

                        //Alumbrado publico
                        case '34':
                            $valCredito = $descuentoIntereses->val_alumbrado;
                            $valDebito = $descuentoIntereses->val_alumbrado;
                            $valPpto = $descuentoIntereses->val_alumbrado;
                            $strDetalle = 'Ingreso Impuesto sobre el Servicio de Alumbrado Publico '.$tesoliquidapredial_det->vigliquidada;
                            $strDetalleRec = 'Reconocimiento Ingreso Impuesto sobre el Servicio de Alumbrado Publico '.$tesoliquidapredial_det->vigliquidada;

                            $arrCuentasContables = $this->selectCuentasContables($DB, $valueConceptos->concepto);

                            foreach ($arrCuentasContables as $key => $valueCuentasContables) {
                                if ($valCredito > 0){
                                    if($valueCuentasContables->credito === 'S'){
                                        //Crédito
                                        $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalleRec,0, $valCredito);
                                    }else{
                                        //Debito
                                        $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalleRec,$valDebito, 0);
                                        //Crédito
                                        $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $valueCuentasContables->cuenta, $documento_propietario,$strDetalle, 0, $valCredito);

                                        //Débito
                                        $this->insertContabilidadCajaDet($DB, $tesoReciboCajaMaxId, $strCuentaBanco, $documento_propietario,$strDetalle, $valDebito,0);
                                    }
                                }
                            }
                            if($valPpto > 0 && $valueConceptos->cuentapres){
                                $this->insertPresupuesto($DB, $valueConceptos->cuentapres, $tesoReciboCajaMaxId, $valPpto, Carbon::now()->format('Y'), $codigo_ingreso, $valueConceptos->fuente);
                            }
                            break;
                    }
                }
            }

            $DB->commit();
        } catch (\Throwable $e) {
            $DB->rollBack();
            throw $e;
        }
    }

    public function insertPresupuesto($DB, $cuenta, $idRecibo, $valor, $vigencia, $ingreso, $fuente) {
        $DB->table('pptorecibocajappto')->insert([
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

    public function insertContabilidadCajaDet($DB, $idRecibo, $cuenta, $tercero, $detalle, $debito, $credito) {
        $DB->table('comprobante_det')->insert([
            'id_comp' => '5 '.$idRecibo,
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

    public function selectCuentasContables($DB, $concepto) {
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
                ->max('fechainicial')
            )
            ->get();

        return $cuentasContables->toArray();
    }
}
