<?php

namespace App\Helpers\Tesoreria;

use App\Models\Tesoreria\Descuento;
use App\Models\Tesoreria\FacturaPredial;
use App\Models\Tesoreria\Interes;
use App\Models\Tesoreria\Predio;
use PhpOffice\PhpSpreadsheet\Calculation\Statistical\Distributions\F;

class OldLiquidacion
{
    public static function save(array $liquidacion_array, string $user_name, $now = null): int
    {
        $now ??= now();

        $predio = Predio::find($liquidacion_array['predio_id']);

        $selected_vigencias = array_filter($liquidacion_array['vigencias'], function ($vigencia) {
            return $vigencia['selected'] ?? $vigencia['isSelected'] ?? false;
        });

        $total_liquidacion = array_reduce($selected_vigencias, fn ($a, $v) => $a + $v['total_liquidacion'], 0);
        $total_predial = array_reduce($selected_vigencias, fn ($a, $v) => $a + $v['predial'], 0);
        $total_bomberil = array_reduce($selected_vigencias, fn ($a, $v) => $a + $v['bomberil'], 0);
        $total_ambiental = array_reduce($selected_vigencias, fn ($a, $v) => $a + $v['ambiental'], 0);
        $total_intereses = array_reduce($selected_vigencias, fn ($a, $v) => $a + $v['total_intereses'], 0);
        $total_predial_intereses = array_reduce($selected_vigencias, fn ($a, $v) => $a + $v['predial_intereses'], 0);
        $total_bomberil_intereses = array_reduce($selected_vigencias, fn ($a, $v) => $a + $v['bomberil_intereses'], 0);
        $total_ambiental_intereses = array_reduce($selected_vigencias, fn ($a, $v) => $a + $v['ambiental_intereses'], 0);
        $total_predial_descuento = array_reduce($selected_vigencias, fn ($a, $v) => $a + $v['predial_descuento'], 0);
        $total_predial_descuento_intereses = array_reduce($selected_vigencias, fn ($a, $v) => $a + $v['predial_descuento_intereses'], 0);
        $total_bomberil_descuento_intereses = array_reduce($selected_vigencias, fn ($a, $v) => $a + $v['bomberil_descuento_intereses'], 0);
        $total_ambiental_descuento_intereses = array_reduce($selected_vigencias, fn ($a, $v) => $a + $v['ambiental_descuento_intereses'], 0);

        $DB = tenant()->financieroDB();

        $tesoliquidapredial = $DB->table('tesoliquidapredial')->insertGetId([
            'codigocatastral' => substr($predio->codigo_catastro, 0, 30),
            'fecha' => $now,
            'vigencia' => substr($now->year, 0, 4),
            'tercero' => substr($predio->main_propietario()->documento, 0, 30),
            'tasamora' => Interes::getInteresVigente(now())?->moratorio ?? 0,
            'descuento' => Descuento::getDescuentoIncentivo(),
            'tasapredial' => $predio->latest_avaluo()->tasa_por_mil,
            'totaliquida' => $total_liquidacion,
            'totalpredial' => $total_predial,
            'totalbomb' => $total_bomberil,
            'totalmedio' => $total_ambiental,
            'totalinteres' => $total_intereses,
            'intpredial' => $total_predial_intereses,
            'intbomb' => $total_bomberil_intereses,
            'intmedio' => $total_ambiental_intereses,
            'totaldescuentos' => $total_predial_descuento +
                $total_predial_descuento_intereses +
                $total_bomberil_descuento_intereses +
                $total_ambiental_descuento_intereses,
            'concepto' => substr('Años Liquidados: ' . implode(' ', array_column($selected_vigencias, 'vigencia')), 0, 200),
            'estado' => 'S',
            'ord' => sprintf('%03d', $predio->main_propietario()->orden),
            'tot' => sprintf('%03d', $predio->total)
        ]);

        foreach ($selected_vigencias as $vigencia) {
            $DB->table('tesoliquidapredial_desc')->insert([
                'id_predial' => $tesoliquidapredial,
                'cod_catastral' => substr($predio->codigo_catastro, 0, 30),
                'vigencia' => (string) $vigencia['vigencia'],
                'descuentointpredial' => $vigencia['predial_descuento_intereses'],
                'descuentointbomberil' => $vigencia['bomberil_descuento_intereses'],
                'descuentointambiental' => $vigencia['ambiental_descuento_intereses'],
                'val_alumbrado' => $vigencia['alumbrado'],
                'cobro_papeleria' => $vigencia['estatuto']['recibo_caja'],
                'estado' => 'S',
                'user' => substr($user_name, 0, 50)
            ]);

            $DB->table('tesoliquidapredial_det')->insert([
                'idpredial' => $tesoliquidapredial,
                'vigliquidada' => (string) $vigencia['vigencia'],
                'avaluo' => $vigencia['valor_avaluo'],
                'tasav' => $vigencia['tasa_por_mil'],
                'predial' => $vigencia['predial'],
                'intpredial' => $vigencia['predial_intereses'],
                'bomberil' => $vigencia['bomberil'],
                'intbomb' => $vigencia['bomberil_intereses'],
                'medioambiente' => $vigencia['ambiental'],
                'intmedioambiente' => $vigencia['ambiental_intereses'],
                'descuentos' => $vigencia['predial_descuento'],
                'totaliquidavig' => $vigencia['total_liquidacion'],
                'estado' => 'S'
            ]);
        }

        tenant()->financieroDBClose();

        return $tesoliquidapredial;
    }

    public static function set_paid(FacturaPredial|int $facturaPredial)
    {
        if ($facturaPredial == null) {
            return;
        }

        if ($facturaPredial instanceof FacturaPredial) {
            $facturaPredial = $facturaPredial->id;
        }

        $DB = tenant()->financieroDB();

        $DB->table('tesoliquidapredial')
            ->where('idpredial', $facturaPredial)
            ->update(['estado' => 'P']);

        $tesoliquidapredial = $DB->table('tesoliquidapredial')
            ->where('idpredial', $facturaPredial)
            ->first();

        $tesoliquidapredial_det = $DB->table('tesoliquidapredial_det')
            ->where('idpredial', $facturaPredial)
            ->get();

        foreach ($tesoliquidapredial_det as $row) {
            $DB->table('tesoprediosavaluos')
                ->where('codigocatastral', $tesoliquidapredial->codigocatastral)
                ->where('vigencia', $row->vigliquidada)
                ->update(['pago' => 'S']);
        }

        tenant()->financieroDBClose();
    }

    public static function updateStatusCancel(FacturaPredial|int $facturaPredial){
        if ($facturaPredial instanceof FacturaPredial) {
            $facturaPredial = $facturaPredial->id;
        }

        $DB = tenant()->financieroDB();
        $DB->table('tesoliquidapredial')
            ->where('idpredial', $facturaPredial)
            ->update(['estado' => 'N']);
            
        $DB->table('tesoliquidapredial_det')
            ->where('idpredial', $facturaPredial)
            ->update(['estado' => 'N']);
            
        $DB->table('tesoliquidapredial_desc')
            ->where('id_predial', $facturaPredial)
            ->update(['estado' => 'N']);
            
        tenant()->financieroDBClose();
    }
}
