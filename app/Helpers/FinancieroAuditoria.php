<?php

namespace App\Helpers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FinancieroAuditoria
{
    protected $tablaAuditoria, $tablaFuncion, $nombreIdFuncion;

    public function __construct($tablaAuditoria, $tablaFuncion, $nombreIdFuncion) {
        $this->tablaAuditoria = $tablaAuditoria;
        $this->tablaFuncion = $tablaFuncion;
        $this->nombreIdFuncion = $nombreIdFuncion;
    }

    public function insert(Request $request, string $strAccion, string $strConsecutivo, string $nombreFuncion, $now = null) {
        try {
            $now ??= now();
            //$strAccion = strClean(ucwords(strtolower($strAccion)));
            $strAccion = ucwords(strtolower($strAccion));
            $nombreFuncion = ucwords(strtolower($nombreFuncion));

            $intFuncion = $this->verificaNombreFuncion($nombreFuncion);

            $usuario = DB::table('usuarios')->where('usu_usu', $request->user()?->username)->first();

            $maxId = DB::table($this->tablaAuditoria)->max('id') ?? 0;

            DB::table($this->tablaAuditoria)->insert([
                'id' => $maxId + 1,
                $this->nombreIdFuncion => $intFuncion,
                'accion' => $strAccion,
                'cedula' => $usuario?->cc_usu,
                'usuario' => $usuario?->usu_usu,
                'ip' => $request->ip(),
                'fecha_hora' => $now,
                'consecutivo' => $strConsecutivo
            ]);
        } catch (\Exception $e) {
            Log::error('Excepcion al intentar insertar FinancieroAuditoria: ' . $e->getMessage());
        }
    }

    private function verificaNombreFuncion($nombreFuncion) {
        $funcion = DB::table($this->tablaFuncion)->where('nombre', $nombreFuncion)->first()?->id;

        if ($funcion === null) {
            $funcion = (DB::table($this->tablaFuncion)->max('id') ?? 0) + 1;
            DB::table($this->tablaFuncion)->insert(['id' => $funcion, 'nombre' => $nombreFuncion]);
        }

        return $funcion;
    }
}
