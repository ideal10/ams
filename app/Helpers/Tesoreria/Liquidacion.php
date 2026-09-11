<?php

namespace App\Helpers\Tesoreria;

use App\Helpers\Round;
use App\Models\Tesoreria\Descuento;
use App\Models\Tesoreria\Estatuto;
use App\Models\Tesoreria\Interes;
use App\Models\Tesoreria\Predio;
use App\Models\Tesoreria\PredioAvaluo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Liquidacion
{
    private Predio $predio;
    private Collection $estatutos;
    private Collection $avaluos;
    private Collection $intereses;

    public Collection $results;
    public bool $has_deuda = false;
    public ?bool $force_descuento;
    public ?bool $force_intereses;
    public int $descuento_incentivo = 0;
    public int $descuento_intereses = 0;
    public float $total_liquidacion = 0;
    public float $total_predial = 0;
    public float $total_predial_descuento = 0;
    public float $total_predial_intereses = 0;
    public float $total_predial_descuento_intereses = 0;
    public float $total_bomberil = 0;
    public float $total_bomberil_intereses = 0;
    public float $total_bomberil_descuento_intereses = 0;
    public float $total_ambiental = 0;
    public float $total_ambiental_intereses = 0;
    public float $total_ambiental_descuento_intereses = 0;
    public float $total_alumbrado = 0;
    public float $total_cobro_recibo_caja = 0;
    public float $total_intereses = 0;
    public float $intereses_totales_sin_descuento = 0;

    public function __construct($force_descuento = null, $force_intereses = null, $now = null)
    {
        $this->force_descuento = $force_descuento;
        $this->force_intereses = $force_intereses;

        $this->estatutos = Estatuto::all();
        $this->intereses = Interes::all();
        $this->descuento_incentivo = Descuento::getDescuentoIncentivo($now);
        $this->descuento_intereses = Descuento::getDescuentoIntereses($now);
    }

    public function liquidar(Predio $predio, array|null $vigencias = null, $now = null)
    {
        $this->total_liquidacion = 0;
        $this->total_predial = 0;
        $this->total_predial_descuento = 0;
        $this->total_predial_intereses = 0;
        $this->total_predial_descuento_intereses = 0;
        $this->total_bomberil = 0;
        $this->total_bomberil_intereses = 0;
        $this->total_bomberil_descuento_intereses = 0;
        $this->total_ambiental = 0;
        $this->total_ambiental_intereses = 0;
        $this->total_ambiental_descuento_intereses = 0;
        $this->total_alumbrado = 0;
        $this->total_cobro_recibo_caja = 0;
        $this->total_intereses = 0;
        $this->intereses_totales_sin_descuento = 0;

        $this->predio = $predio;

        $now ??= now();

        if ($this->predio->relationLoaded('avaluos')) {
            $vigencias ??= $this->predio->avaluos->filter(fn($a) => $a->vigencia <= $now->year)->pluck('vigencia');
        } else {
            $vigencias ??= $this->predio->avaluos()->where('vigencia', '<=', $now->year)->pluck('vigencia');
        }

        // $intereses = $this->intereses->whereIn('vigencia', $vigencias);
        $intereses = $this->intereses->where('vigencia', $now->year);

        if ($this->predio->relationLoaded('avaluos')) {
            $this->avaluos = $this->predio->avaluos
                ->whereIn('vigencia', $vigencias)
                ->sortBy('vigencia')
                ->values();
        } else {
            $this->avaluos = $this->predio->avaluos()
                ->whereIn('vigencia', $vigencias)
                ->orderBy('vigencia')
                ->get();
        }

        $this->has_deuda = $this->avaluos
            ->where('vigencia', '<>', $now->year)
            ->where('pagado', false)
            ->isNotEmpty();

        $this->results = new Collection;

        foreach ($this->avaluos as $avaluo) {
            if (($result = $this->liquidar_avaluo($avaluo, $intereses, $now)) !== null) {
                $this->results->push($result);
            }
        }
    }

    public function toArray() : array
    {
        return [
            'vigencias' => $this->results->sortByDesc('vigencia')->values()->all(),
            'predio_id' => $this->predio->id,
            'codigo_catastro' => $this->predio->codigo_catastro,
            'total_liquidacion' => $this->total_liquidacion,
            'total_predial' => $this->total_predial,
            'total_predial_descuento' => $this->total_predial_descuento,
            'total_predial_intereses' => $this->total_predial_intereses,
            'total_predial_descuento_intereses' => $this->total_predial_descuento_intereses,
            'total_bomberil' => $this->total_bomberil,
            'total_bomberil_intereses' => $this->total_bomberil_intereses,
            'total_bomberil_descuento_intereses' => $this->total_bomberil_descuento_intereses,
            'total_ambiental' => $this->total_ambiental,
            'total_ambiental_intereses' => $this->total_ambiental_intereses,
            'total_ambiental_descuento_intereses' => $this->total_ambiental_descuento_intereses,
            'total_alumbrado' => $this->total_alumbrado,
            'total_cobro_recibo_caja' => $this->total_cobro_recibo_caja,
            'total_intereses' => $this->total_intereses,
            'intereses_totales_sin_descuento' => $this->intereses_totales_sin_descuento
        ];
    }

    private function do_norma_predial($avaluo, $liquidacion, $liquidacion_anterior): array
    {
        $estatuto = $this->estatutos
            ->where('vigencia_desde', '<=', $avaluo->vigencia)
            ->where('vigencia_hasta', '>=', $avaluo->vigencia)
            ->first();

        // FIXME: Is this needed?
        $estatuto->norma_predial_tasa ??= 100;
        /* if (empty($estatuto->norma_predial_tasa) || $this->predio->informacion_on($avaluo->vigencia)->hectareas > 100) {
            $estatuto->norma_predial_tasa = 100;
        } */
        if (empty($estatuto->norma_predial_tasa)) {
            $estatuto->norma_predial_tasa = 100;
        }

        $predial_anterior = $liquidacion_anterior['predial'];
        $predial_anterior_norma = $predial_anterior + $this->calculate_tarifa(
            $predial_anterior,
            $estatuto->norma_predial_tasa,
            false,
            $estatuto->redondeo_miles
        );
        $info = $this->predio->informacion_on($avaluo->vigencia);
        $info_anterior = $this->predio->informacion_on($liquidacion_anterior['vigencia']);

        // Convert dates from UTC in database to local timezone
        // TODO: This is a workaround, this is not good, this needs to be solved in another way later
        $info_created_at = Carbon::create($info->created_at, timezone: 'America/Bogota');
        $info_anterior_created_at = Carbon::create($info_anterior->created_at, timezone: 'America/Bogota');

        $has_changed = $info_anterior === null ||
            Carbon::create($avaluo->vigencia, timezone: 'America/Bogota')->year != $info_created_at->year ||
            Carbon::create($liquidacion_anterior['vigencia'], timezone: 'America/Bogota')->year != $info_anterior_created_at->year ||
            ($info_anterior->area_construida == 0 && $info->area_construida > 0);

        $codigo_destino_economico = $info->codigo_destino_economico ?? '';
        $predio_destino_economico = $codigo_destino_economico->codigo ?? '';
        //$predio_destino_economico = '';
        $liquidacion['predial'] = (! $has_changed) && ($liquidacion['predial'] > $predial_anterior_norma) && $predial_anterior_norma > 0 && $predio_destino_economico != 'R' && $predio_destino_economico != 'S'
            ? $predial_anterior_norma
            : $liquidacion['predial'];

        return $liquidacion;
    }

    private function do_norma_ambiental($avaluo, $liquidacion, $liquidacion_anterior): array
    {
        $estatuto = $this->estatutos
            ->where('vigencia_desde', '<=', $avaluo->vigencia)
            ->where('vigencia_hasta', '>=', $avaluo->vigencia)
            ->first();

        $estatuto->norma_ambiental_tasa ??= 100;

        $ambiental_anterior = $liquidacion_anterior['ambiental'];
        $ambiental_anterior_norma = $ambiental_anterior + $this->calculate_tarifa(
            $ambiental_anterior,
            $estatuto->norma_ambiental_tasa,
            false,
            $estatuto->redondeo_miles
        );

        $info = $this->predio->informacion_on($avaluo->vigencia);
        $info_anterior = $this->predio->informacion_on($liquidacion_anterior['vigencia']);

        // Convert dates from UTC in database to local timezone
        // TODO: This is a workaround, this is not good, this needs to be solved in another way later
        $info_created_at = Carbon::create($info->created_at, timezone: 'America/Bogota');
        $info_anterior_created_at = Carbon::create($info_anterior->created_at, timezone: 'America/Bogota');

        $has_changed = $info_anterior === null ||
            Carbon::create($avaluo->vigencia, timezone: 'America/Bogota')->year != $info_created_at->year ||
            Carbon::create($liquidacion_anterior['vigencia'], timezone: 'America/Bogota')->year != $info_anterior_created_at->year ||
            ($info_anterior->area_construida == 0 && $info->area_construida > 0);

        $codigo_destino_economico = $info->codigo_destino_economico ?? '';
        $predio_destino_economico = $codigo_destino_economico->codigo ?? '';
        //$predio_destino_economico = '';
        $liquidacion['ambiental'] = (! $has_changed) && ($liquidacion['ambiental'] > $ambiental_anterior_norma) && $predio_destino_economico != 'R' && $predio_destino_economico != 'S'
            ? $ambiental_anterior_norma
            : $liquidacion['ambiental'];

        return $liquidacion;
    }

    private function do_norma_bomberil($avaluo, $liquidacion, $liquidacion_anterior): array
    {
        $estatuto = $this->estatutos
            ->where('vigencia_desde', '<=', $avaluo->vigencia)
            ->where('vigencia_hasta', '>=', $avaluo->vigencia)
            ->first();

        $estatuto->norma_bomberil_tasa ??= 100;

        $bomberil_anterior = $liquidacion_anterior['bomberil'];
        $bomberil_anterior_norma = $bomberil_anterior + $this->calculate_tarifa(
            $bomberil_anterior,
            $estatuto->norma_bomberil_tasa,
            false,
            $estatuto->redondeo_miles
        );

        $info = $this->predio->informacion_on($avaluo->vigencia);
        $info_anterior = $this->predio->informacion_on($liquidacion_anterior['vigencia']);

        // Convert dates from UTC in database to local timezone
        // TODO: This is a workaround, this is not good, this needs to be solved in another way later
        $info_created_at = Carbon::create($info->created_at, timezone: 'America/Bogota');
        $info_anterior_created_at = Carbon::create($info_anterior->created_at, timezone: 'America/Bogota');

        $has_changed = $info_anterior === null ||
            Carbon::create($avaluo->vigencia, timezone: 'America/Bogota')->year != $info_created_at->year ||
            Carbon::create($liquidacion_anterior['vigencia'], timezone: 'America/Bogota')->year != $info_anterior_created_at->year ||
            ($info_anterior->area_construida == 0 && $info->area_construida > 0);

        $codigo_destino_economico = $info->codigo_destino_economico ?? '';
        $predio_destino_economico = $codigo_destino_economico->codigo ?? '';
        //$predio_destino_economico = '';
        $liquidacion['bomberil'] = (! $has_changed) && ($liquidacion['bomberil'] > $bomberil_anterior_norma) && $predio_destino_economico != 'R' && $predio_destino_economico != 'S'
            ? $bomberil_anterior_norma
            : $liquidacion['bomberil'];

        return $liquidacion;
    }

    private function liquidacion_anterior($result, $current_avaluo, $recursion_level = 0): ?array
    {
        if ($recursion_level > 30) {
            return null;
        }

        if ($this->predio->relationLoaded('avaluos')) {
            $avaluo = $this->predio->avaluos
                ->where('tasa_por_mil', '!=', -1.0)
                ->firstWhere('vigencia', $current_avaluo->vigencia - 1);
        } else {
            $avaluo = $this->predio->avaluos()
                ->whereNot('tasa_por_mil', -1.0)
                ->firstWhere('vigencia', $current_avaluo->vigencia - 1);
        }

        if ($avaluo === null) {
            return null;
        }

        $resultEstatutoAnterior = [
            'estatuto' => $this->estatutos
                ->where('vigencia_desde', '<=', $avaluo->vigencia)
                ->where('vigencia_hasta', '>=', $avaluo->vigencia)
                ->first(),
        ];

        $predial_anterior = $this->calculate_tarifa($avaluo->valor_avaluo, $avaluo->tasa_por_mil, true, $resultEstatutoAnterior['estatuto']->redondeo_miles);

        $liquidacion = [
            'vigencia' => $avaluo->vigencia,
            'predial' => $resultEstatutoAnterior['estatuto']->min_predial > $predial_anterior
                ? $resultEstatutoAnterior['estatuto']->min_predial
                : $predial_anterior,
            'ambiental' => 0,
            'bomberil' => 0,
        ];

        $liquidacion['ambiental'] = $this->calculate_tarifa(
            $result['estatuto']->ambiental_predial ? $liquidacion['predial'] : $avaluo->valor_avaluo,
            $result['estatuto']->ambiental_tasa,
            $result['estatuto']->ambiental_tarifa,
            $resultEstatutoAnterior['estatuto']->redondeo_miles
        );

        $liquidacion['bomberil'] = $this->calculate_tarifa(
            $result['estatuto']->bomberil_predial ? $liquidacion['predial'] : $avaluo->valor_avaluo,
            $result['estatuto']->bomberil_tasa,
            $result['estatuto']->bomberil_tarifa,
            $resultEstatutoAnterior['estatuto']->redondeo_miles
        );

        $liquidacion_anterior = $this->liquidacion_anterior($result, $avaluo, $recursion_level + 1);

        if ($liquidacion_anterior !== null) {
            $liquidacion = $this->do_norma_predial($avaluo, $liquidacion, $liquidacion_anterior);

            if ($result['estatuto']->norma_ambiental) {
                $liquidacion = $this->do_norma_ambiental($avaluo, $liquidacion, $liquidacion_anterior);
            }

            if ($result['estatuto']->norma_bomberil) {
                $liquidacion = $this->do_norma_bomberil($avaluo, $liquidacion, $liquidacion_anterior);
            }
        }

        return $liquidacion;
    }

    private function liquidar_avaluo(PredioAvaluo $avaluo, Collection $intereses, $now)
    {
        if ($avaluo->pagado) {
            return null;
        }

        $result = [
            'vigencia' => $avaluo->vigencia,
            'avaluo_id' => $avaluo->id,
            'estatuto' => $this->estatutos
                ->where('vigencia_desde', '<=', $avaluo->vigencia)
                ->where('vigencia_hasta', '>=', $avaluo->vigencia)
                ->first(),
            'valor_avaluo' => 0,
            'tasa_por_mil' => 0,
            'predial' => 0,
            'predial_descuento' => 0,
            'bomberil' => 0,
            'ambiental' => 0,
            'alumbrado' => 0,
            'cobro_recibo_caja' => 0,
            'total_liquidacion' => 0,
            'dias_mora' => 0,
            'predial_intereses' => 0,
            'predial_descuento_intereses' => 0,
            'bomberil_intereses' => 0,
            'bomberil_descuento_intereses' => 0,
            'ambiental_intereses' => 0,
            'ambiental_descuento_intereses' => 0,
            'descuento_intereses' => 0,
            'total_intereses' => 0,
            'intereses_totales_sin_descuento' => 0
        ];

        $result['valor_avaluo'] = $avaluo->valor_avaluo;
        $result['tasa_por_mil'] = $avaluo->tasa_por_mil;

        if ($result['estatuto'] === null || $result['tasa_por_mil'] === -1.0) {
            return $result;
        }

        if (($result['vigencia'] != $now->year) || ((! $result['estatuto']->descuento_incentivo_deuda) && $this->has_deuda)) {
            $apply_descuento = false;
            $apply_mora = true;
        } else {
            $apply_descuento = $this->descuento_incentivo >= 0;
            $apply_mora = $this->descuento_incentivo < 0;
        }

        if ($this->force_descuento !== null) {
            $apply_descuento = $this->force_descuento;
        }

        if ($this->force_intereses !== null) {
            $apply_mora = $this->force_intereses;
        }

        $result['predial'] = $this->calculate_tarifa($result['valor_avaluo'], $result['tasa_por_mil'], true, $result['estatuto']->redondeo_miles);

        $info = $this->predio->informacion_on($avaluo->vigencia);

        if ($result['estatuto']->norma_predial) {
            $liquidacion_anterior = $this->results
                ->where('tasa_por_mil', '<>', -1.0)
                ->firstWhere('vigencia', $avaluo->vigencia - 1)
            ?? $this->liquidacion_anterior($result, $avaluo);

            if ($liquidacion_anterior !== null) {
                $liquidacion_anterior['predial'] = $liquidacion_anterior['predial'] > $result['estatuto']->min_predial ? $liquidacion_anterior['predial'] : $result['estatuto']->min_predial;
                $result = $this->do_norma_predial($avaluo, $result, $liquidacion_anterior);
            }
        }

        if ($apply_descuento) {
            $result['predial_descuento'] = $this->calculate_tarifa($result['predial'], $this->descuento_incentivo, false, $result['estatuto']->redondeo_miles);
            $result['predial'] -= $result['predial_descuento'];
        }

        $result['predial'] = $result['predial'] > $result['estatuto']->min_predial
            ? $result['predial'] : $result['estatuto']->min_predial;

        if ($result['estatuto']->bomberil) {
            $result['bomberil'] = $this->calculate_tarifa(
                $result['estatuto']->bomberil_predial ? $result['predial'] : $result['valor_avaluo'],
                $result['estatuto']->bomberil_tasa,
                $result['estatuto']->bomberil_tarifa,
                $result['estatuto']->redondeo_miles
            );

            if ($result['estatuto']->norma_bomberil) {
                $liquidacion_anterior = $this->results
                    ->where('tasa_por_mil', '<>', -1.0)
                    ->firstWhere('vigencia', $avaluo->vigencia - 1)
                    ?? $this->liquidacion_anterior($result, $avaluo);

                if ($liquidacion_anterior !== null && isset($liquidacion_anterior['bomberil'])) {
                    $result = $this->do_norma_bomberil($avaluo, $result, $liquidacion_anterior);
                }
            }

            if ($result['estatuto']->min_bomberil > 0) {
                $result['bomberil'] = $result['bomberil'] > $result['estatuto']->min_bomberil
                    ? $result['bomberil'] : $result['estatuto']->min_bomberil;
            }
        }

        if ($result['estatuto']->ambiental) {
            $result['ambiental'] = $this->calculate_tarifa(
                $result['estatuto']->ambiental_predial ? $result['predial'] : $result['valor_avaluo'],
                $result['estatuto']->ambiental_tasa,
                $result['estatuto']->ambiental_tarifa,
                $result['estatuto']->redondeo_miles
            );

            if ($result['estatuto']->norma_ambiental) {
                $liquidacion_anterior = $this->results
                    ->where('tasa_por_mil', '<>', -1.0)
                    ->firstWhere('vigencia', $avaluo->vigencia - 1)
                    ?? $this->liquidacion_anterior($result, $avaluo);

                if ($liquidacion_anterior !== null && isset($liquidacion_anterior['ambiental'])) {
                    $result = $this->do_norma_ambiental($avaluo, $result, $liquidacion_anterior);
                }
            }
        }

        if ($result['estatuto']->alumbrado) {
            if ($result['estatuto']->alumbrado_rural && $info->get_predio_tipo() === 1) {
                $result['alumbrado'] = $this->calculate_tarifa(
                    $result['valor_avaluo'],
                    $result['estatuto']->alumbrado_tasa,
                    $result['estatuto']->alumbrado_tarifa,
                    $result['estatuto']->redondeo_miles
                );
            } else if ($result['estatuto']->alumbrado_urbano && $info->get_predio_tipo() === 2) {
                $result['alumbrado'] = $this->calculate_tarifa(
                    $result['valor_avaluo'],
                    $result['estatuto']->alumbrado_tasa,
                    $result['estatuto']->alumbrado_tarifa,
                    $result['estatuto']->redondeo_miles
                );
            }
        }

        if ($result['estatuto']->recibo_caja > 0) {
            $result['cobro_recibo_caja'] = $result['estatuto']->recibo_caja;
        }

        $result['total_liquidacion'] = Round::pesos(
            $result['predial'] +
            $result['bomberil'] +
            $result['ambiental'] +
            $result['alumbrado'] +
            $result['estatuto']->recibo_caja
        );

        $lastDescuento = Descuento::getLastDescuentoIncentivo();

        if ($result['estatuto']->inicio_anio == 0 && $lastDescuento !== null) {
            $from = Carbon::create($result['vigencia'], $lastDescuento->hasta + 1, 1);
        } else {
            $from = Carbon::create($result['vigencia']);
        }

        if ($apply_mora) {
            $result['dias_mora'] = Interes::diasMora($from, $now);

            $result['predial_intereses'] = Interes::calculateMoratorio($result['predial'], $from, $now, $intereses);
            $result['predial_descuento_intereses'] = $this->calculate_tarifa(
                $result['predial_intereses'],
                $this->descuento_intereses,
                false,
                $result['estatuto']->redondeo_miles
            );

            if ($result['estatuto']->intereses_bomberil) {
                $result['bomberil_intereses'] = Interes::calculateMoratorio($result['bomberil'], $from, $now, $intereses);
                // FIXME: Incorrect type boolean check for descuento_intereses_bomberil
                $result['bomberil_descuento_intereses'] = $result['estatuto']->desc_intereses_bomberil == 1 ? $this->calculate_tarifa(
                    $result['bomberil_intereses'],
                    $this->descuento_intereses,
                    false,
                    $result['estatuto']->redondeo_miles
                ) : 0;
            }

            $result['ambiental_intereses'] = Interes::calculateMoratorio($result['ambiental'], $from, $now, $intereses);
            // FIXME: Incorrect type boolean check for descuento_intereses_ambiental
            $result['ambiental_descuento_intereses'] = $result['estatuto']->desc_intereses_ambiental == 1 ? $this->calculate_tarifa(
                $result['ambiental_intereses'],
                $this->descuento_intereses,
                false,
                $result['estatuto']->redondeo_miles
            ) : 0;

            $result['descuento_intereses'] = Round::pesos(
                $result['predial_descuento_intereses'] +
                $result['bomberil_descuento_intereses'] +
                $result['ambiental_descuento_intereses']
            );

            $result['total_intereses'] = Round::pesos((
                    $result['predial_intereses'] +
                    $result['bomberil_intereses'] +
                    $result['ambiental_intereses']
                ) - $result['descuento_intereses']
            );

            $result['intereses_totales_sin_descuento'] = Round::pesos(
                $result['predial_intereses'] +
                $result['bomberil_intereses'] +
                $result['ambiental_intereses']
            );

            $result['total_liquidacion'] += $result['total_intereses'];
        }

        $result['estatuto'] = $result['estatuto']->only(
            'nombre', 'norma_predial', 'bomberil', 'ambiental', 'alumbrado', 'recibo_caja'
        );

        $this->total_liquidacion += $result['total_liquidacion'];
        $this->total_predial += $result['predial'];
        $this->total_predial_descuento += $result['predial_descuento'];
        $this->total_predial_intereses += $result['predial_intereses'];
        $this->total_predial_descuento_intereses += $result['predial_descuento_intereses'];
        $this->total_bomberil += $result['bomberil'];
        $this->total_bomberil_intereses += $result['bomberil_intereses'];
        $this->total_bomberil_descuento_intereses += $result['bomberil_descuento_intereses'];
        $this->total_ambiental += $result['ambiental'];
        $this->total_ambiental_intereses += $result['ambiental_intereses'];
        $this->total_ambiental_descuento_intereses += $result['ambiental_descuento_intereses'];
        $this->total_alumbrado += $result['alumbrado'];
        $this->total_cobro_recibo_caja += $result['cobro_recibo_caja'];
        $this->total_intereses += $result['total_intereses'];
        $this->intereses_totales_sin_descuento += $result['intereses_totales_sin_descuento'];

        return $result;
    }

    private static function calculate_tarifa(float $value, float $tarifa, bool $is_tasa_por_mil = true, bool $redondeo_miles = false): float
    {
        return $redondeo_miles ? Round::miles($value * $tarifa * ($is_tasa_por_mil ? 0.001 : 0.01)) : Round::pesos($value * $tarifa * ($is_tasa_por_mil ? 0.001 : 0.01));
    }
}
