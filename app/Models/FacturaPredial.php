<?php

namespace App\Models;

use App\Helpers\OldLiquidacion;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Milon\Barcode\Facades\DNS1DFacade;

class FacturaPredial extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'data' => 'array'
    ];

    public static function getPagueHasta($vigencias, $now = null): \Illuminate\Support\Carbon
    {
        $now ??= now();

        $pague_hasta = $now;

        $deuda = $vigencias->filter(function ($v) {
            return $v['selected'] ?? $v['isSelected'] ?? false;
        })
        ->contains(function ($vigencia) use ($now) {
            return $vigencia['total_intereses'] > 0 || $vigencia['vigencia'] < $now->year;
        });

        if (! $deuda) {
            $pague_hasta = Descuento::lastDay($now);
        }

        return $pague_hasta;
    }

    public static function generateBarcode($id, $total_liquidacion, $pague_hasta)
    {
        $codigo_barras = DB::table('codigosbarras')
            ->where('estado', 'S')
            ->where('tipo', '01')
            ->first(['codigo', 'codini']);

        $barcode = chr(241) . $codigo_barras->codini . $codigo_barras->codigo . '802001' .
            sprintf('%07d', $id) . '111005001' .
            chr(241) . '3900' . sprintf('%010d', $total_liquidacion) .
            chr(241) . '96' . (new Carbon($pague_hasta))->format('Ymd');

        $barcode_human = '(' . $codigo_barras->codini . ')' . $codigo_barras->codigo . '(8020)01' .
            sprintf('%07d', $id) . '111005001' .
            '(3900)' . sprintf('%010d', $total_liquidacion) .
            '(96)' . (new Carbon($pague_hasta))->format('Ymd');

        return [
            'img' => DNS1DFacade::getBarcodePNG($barcode, 'C128'),
            'human' => $barcode_human
        ];
    }

    public static function pay(FacturaPredial|int $facturaPredial)
    {
        OldLiquidacion::set_paid($facturaPredial);

        if (! $facturaPredial instanceof FacturaPredial) {
            $facturaPredial = FacturaPredial::find($facturaPredial);
        }

        if ($facturaPredial == null) {
            return;
        }

        DB::update("UPDATE factura_predials SET data = (SELECT JSON_REPLACE(data, '$.factura_pagada', true) FROM factura_predials WHERE id = ?) WHERE id = ?", [$facturaPredial->id, $facturaPredial->id]);

        //Log::warning('Factura data: ' . print_r($facturaPredial->data, true));

        $vigencias = collect($facturaPredial->data['liquidacion']['vigencias'])->pluck('vigencia');

        $predio = Predio::find($facturaPredial->data['id']);

        $predio
            ->avaluos()
            ->whereIn('vigencia', $vigencias)
            ->update(['pagado' => true]);
    }
}
