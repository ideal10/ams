<?php

namespace App\Organization\Services\Legacy\UtilityServices;

use Illuminate\Support\Facades\DB;

class UtilityServiceLegacyData
{
    public function __construct()
    {}

    public function getLegacyData()
    {
        $db = tenant()->financieroDB([
            'database' => 'u657666394_servicioscuma',
            'username' => 'u657666394_ideal10secuma'
        ]);

        $result = $db->table('srvcortes_detalle as d')
            ->select([
                DB::raw("concat(t.nombre1, ' ', t.nombre2, ' ', t.apellido1, ' ', t.apellido2) as name"),
                't.razonsocial as business_name',
                't.cedulanit as identification_document',
                'cl.cod_usuario as user_code',
                'co.fecha_limite_pago as due_date',
                DB::raw('sum(f.cargo_f) as total_amount'),
            ])
            ->join('srvclientes as cl', 'd.id_cliente', '=', 'cl.id')
            ->join('terceros as t', 'cl.id_tercero', '=', 't.id_tercero')
            ->join('srvcortes as co', 'd.id_corte', '=', 'co.numero_corte')
            ->join('srvfacturas as f', 'd.numero_facturacion', '=', 'f.num_factura')
            ->where('d.estado_pago', '=', 'S')
            ->groupBy('cl.cod_usuario')
            ->get();

        tenant()->financieroDBClose();

        return $result;
    }
}
