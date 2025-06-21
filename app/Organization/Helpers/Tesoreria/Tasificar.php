<?php

namespace App\Organization\Helpers\Tesoreria;

use App\Organization\Models\Tesoreria\Estratificacion;
use App\Organization\Models\Tesoreria\Predio;
use App\Organization\Models\Tesoreria\PredioAvaluo;
use App\Organization\Models\Tesoreria\PredioInformacion;
use App\Organization\Models\Tesoreria\VigenciaUnidadMonetaria;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class Tasificar
{
    public $vigencia_unidad_monetarias;

    public function __construct()
    {
        //$this->vigencia_unidad_monetarias = VigenciaUnidadMonetaria::all();
    }

    public static function tasificar(): void
    {
        $estratificaciones = Estratificacion::all();

        foreach (PredioAvaluo::where('tasa_por_mil', -1)
            ->orderBy('predio_id')
            ->orderBy('vigencia')
            ->lazyById() as $avaluo) {

            $informacion = $avaluo->predio->informacion_on($avaluo->vigencia);

            if ($informacion === null) {
                Log::error('tenant: ' . tenant()->id . ', No se encontró información para el predio: ' . $avaluo->predio->id);
                continue;
            }

            self::tasificar_avaluo($avaluo, $informacion, $estratificaciones);
        }
    }

    private static function tasificar_avaluo(PredioAvaluo $avaluo, PredioInformacion $informacion, $estratificaciones): void
    {
        if ($informacion->codigo_destino_economico->destino_economico === null) {
            Log::error('tenant: ' . tenant()->id . ', No se encontró destino económico para el predio: ' . $avaluo->predio->id . ', vigencia: ' . $avaluo->vigencia);
            return;
        }

        $estratificacionesAvaluo = $estratificaciones
            ->where('vigencia', $avaluo->vigencia)
            ->where('predio_tipo_id', $informacion->get_predio_tipo())
            ->where('destino_economico_id', $informacion->codigo_destino_economico->destino_economico->id);

        if ($estratificacionesAvaluo->count() === 0) {
            Log::warning('tenant: ' . tenant()->id . ', No se encontró estratificación para el predio: ' . $avaluo->predio->id . ', vigencia: ' . $avaluo->vigencia);
            return;
        }

        $found = false;

        foreach($estratificacionesAvaluo as $estratificacion) {
            if (self::check_estratificacion($avaluo, $informacion, $estratificacion)) {
                $found = true;
                break;
            }
        }

        if (! $found) {
            Log::warning('tenant: ' . tenant()->id . ', No se tasificó el predio: ' . $avaluo->predio->id . ', vigencia: ' . $avaluo->vigencia);
        }
    }

    private static function check_estratificacion($avaluo, $informacion, $estratificacion)
    {
        $vigencia_unidad_monetarias_t= VigenciaUnidadMonetaria::all();
        if ($estratificacion->tarifa_type === '\App\Organization\Models\Tesoreria\RangoAvaluo') {
            $rangoAvaluo = $estratificacion->tarifa;

            if ($rangoAvaluo->unidad_monetaria->nombre === 'Unidad') {
                $vigencia_unidad = $vigencia_unidad_monetarias_t
                    ->where('unidad_monetaria_id', $rangoAvaluo->unidad_monetaria->id)
                    ->first();

                if ($vigencia_unidad === null || $vigencia_unidad->valor != 1.0) {
                    throw new RuntimeException('La unidad monetaria "Unidad" no tiene valor 1!');
                }
            } else {
                $vigencia_unidad =$vigencia_unidad_monetarias_t
                    ->where('unidad_monetaria_id', $rangoAvaluo->unidad_monetaria->id)
                    ->where('vigencia', $avaluo->vigencia)
                    ->first();

                if ($vigencia_unidad === null) {
                    Log::error('No se encontró vigencia unidad monetaria para la vigencia ' . $avaluo->vigencia);
                    return false;
                }
            }

            $valor_avaluo = ceil($avaluo->valor_avaluo / $vigencia_unidad->valor);
            $desde = (float) $rangoAvaluo->desde;
            $hasta = (float) $rangoAvaluo->hasta;

            if ($valor_avaluo >= $desde && (($hasta == -1.0) || $valor_avaluo <= $hasta)) {
                $avaluo->tasa_por_mil = $estratificacion->tasa;
                $avaluo->save();

                return true;
            } else {
                Log::debug('tenant: ' . tenant()->id . ', El avaluo ' . $valor_avaluo . ' no está en el rango (' . $desde . ', ' . $hasta . ') ' . $vigencia_unidad->unidad_monetaria->nombre);
            }
        } else if ($estratificacion->tarifa_type === '\App\Organization\Models\Tesoreria\PredioEstrato') {
            $predioEstrato = $estratificacion->tarifa;

            if ($informacion->predio_estrato_id === $predioEstrato->id) {
                $avaluo->tasa_por_mil = $estratificacion->tasa;
                $avaluo->save();

                return true;
            }
        } else {
            throw new RuntimeException('Tipo de tarifa no soportado');
        }

        return false;
    }
}
