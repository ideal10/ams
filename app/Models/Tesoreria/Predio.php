<?php

namespace App\Models\Tesoreria;

use App\Helpers\Tesoreria\Liquidacion;
use App\Helpers\Censor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Predio extends Model
{
    use SoftDeletes;

    protected $fillable = ['codigo_catastro', 'total', 'main_propietario_id'];

    /**
     * Get the predio avaluos for the predio
     */
    public function avaluos(): HasMany
    {
        return $this->hasMany(PredioAvaluo::class);
    }

    /**
     * Get the predio informacions for the predio
     */
    public function informacions(): HasMany
    {
        return $this->hasMany(PredioInformacion::class);
    }

    /**
     * Get the predio propietarios for the predio
     */
    public function propietarios(): HasMany
    {
        return $this->hasMany(PredioPropietario::class);
    }

    /**
     * Get the latest predio avaluo for the predio
     */
    public function latest_avaluo(): PredioAvaluo|null
    {
        if ($this->relationLoaded('avaluos')) {
            return $this->avaluos->sortByDesc('vigencia')->first();
        }

        return $this->avaluos()
            ->orderByDesc('vigencia')
            ->first();
    }

    /**
     * Get the latest predio avaluo for the predio
     */
    public function latest_informacion($withTrashed = false): PredioInformacion|null
    {
        if ($this->relationLoaded('informacions')) {
            return $this->informacions->sortByDesc('created_at')->first();
        }

        return $this->informacions()
            ->withTrashed($withTrashed)
            ->orderByDesc('created_at')
            ->first();
    }

    /**
     * Get the closest avaluo for a given vigencia
     */
    public function avaluo_on($vigencia): PredioAvaluo|null
    {
        $vigenciaYear = Carbon::create($vigencia)->year;
        if ($this->relationLoaded('avaluos')) {
            return $this->avaluos
                ->where('vigencia', '<=', $vigenciaYear)
                ->sortByDesc('vigencia')
                ->first() ?? $this->latest_avaluo();
        }

        return $this->avaluos()
                ->where('vigencia', '<=', $vigenciaYear)
                ->orderByDesc('vigencia')
                ->first()
            ?? $this->latest_avaluo();
    }

    /**
     * Get the closest informacion for a given vigencia
     */
    public function informacion_on($vigencia): PredioInformacion|null
    {
        $vigenciaDate = Carbon::create($vigencia)->endOfYear();
        if ($this->relationLoaded('informacions')) {
            return $this->informacions
                ->filter(fn($info) => $info->created_at <= $vigenciaDate)
                ->sortByDesc('created_at')
                ->first() ?? $this->latest_informacion();
        }

        return $this->informacions()
                ->where('created_at', '<=', $vigenciaDate)
                ->orderByDesc('created_at')
                ->first()
            ?? $this->latest_informacion();
    }

    /**
     * Get the closest main propietario for a given vigencia
     */
    public function main_propietario_on($vigencia): PredioPropietario|null
    {
        $vigenciaDate = Carbon::create($vigencia)->endOfYear();

        if ($this->relationLoaded('propietarios')) {
            $propietariosOnDate = $this->propietarios->filter(fn($prop) => $prop->created_at <= $vigenciaDate);
            return $propietariosOnDate->where('orden', $this->main_propietario)->sortByDesc('created_at')->first()
            ?? $propietariosOnDate->sortByDesc('created_at')->sortBy('orden')->first()
            ?? $this->main_propietario();
        }

        return $this->propietarios()
                ->where('created_at', '<=', $vigenciaDate)
                ->where('orden', $this->main_propietario)
                ->orderByDesc('created_at')
                ->first()
            ?? $this->propietarios()
                ->where('created_at', '<=', $vigenciaDate)
                ->orderByDesc('created_at')
                ->orderBy('orden')
                ->first()
            ?? $this->main_propietario();
    }

    /**
     * Get the main predio propietario for the predio
     */
    public function main_propietario($withTrashed = false): PredioPropietario|null
    {
        if ($this->relationLoaded('propietarios')) {
            return $this->propietarios->where('orden', $this->main_propietario)->sortByDesc('created_at')->first()
            ?? $this->propietarios->sortByDesc('created_at')->sortBy('orden')->first();
        }

        return $this->propietarios()
            ->withTrashed($withTrashed)
            ->where('orden', $this->main_propietario)
            ->orderByDesc('created_at')
            ->first()
        ?? $this->propietarios()
            ->withTrashed($withTrashed)
            ->orderByDesc('created_at')
            ->orderBy('orden')
            ->first();
    }

    public function factura_predials(): Collection
    {
        return FacturaPredial::where('data->id', $this->id)->get();
    }

    /**
     * Get a predio by searching a query
     */
    public static function search(string|null $query, bool $sensible = true)
    {
        if (! $query) {
            return [];
        }

        $prediosQuery = Predio::select(DB::raw('distinct predios.*'))
            ->join('predio_informacions', 'predios.id', '=', 'predio_informacions.predio_id')
            ->where('codigo_catastro', 'like', '%' . $query . '%')
            ->orWhere('direccion', 'like', '%' . $query . '%')
            ->orWhere('matricula_inmobiliaria', 'like', '%' . $query . '%');

        if (! $sensible) {
            $prediosQuery = $prediosQuery
                ->join('predio_propietarios', 'predios.id', '=', 'predio_propietarios.predio_id')
                ->orWhere('documento', 'like', '%' . $query . '%')
                ->orWhere('nombre_propietario', 'like', '%' . $query . '%');
        }

        $predios = [];

        foreach ($prediosQuery->take(50)->get() as $predio) {
            if ($predio->main_propietario() === null) {
                continue;
            }

            array_push($predios, [
                'id' => $predio->id,
                'codigo_catastro' => $predio->codigo_catastro,
                'total' => sprintf('%03d', $predio->total),
                'orden' => sprintf('%03d', $predio->main_propietario()->orden),
                'direccion' => $predio->latest_informacion()->direccion ?? '',
                'documento' => $sensible
                    ? Censor::str($predio->main_propietario()->documento, -2)
                    : $predio->main_propietario()->documento,
                'nombre_propietario' => $sensible
                    ? Censor::str($predio->main_propietario()->nombre_propietario)
                    : $predio->main_propietario()->nombre_propietario,
                'predio_tipo' => $predio->latest_informacion()->predio_tipo->nombre ?? '',
                'matricula_inmobiliaria' => $predio->latest_informacion()->matricula_inmobiliaria ?? '',
            ]);
        }

        return $predios;
    }

    public static function show($id, $sensible = true, $now = null)
    {
        $predio = $id instanceof Predio ? $id : self::find($id);

        if ($predio === null) {
            return null;
        }

        $liquidacion = new Liquidacion;
        $liquidacion->liquidar($predio, null, $now);

        $main_propietario = $predio->main_propietario();
        $latest_info = $predio->latest_informacion();

        $codigo_destino_economico = $latest_info->codigo_destino_economico ?? '';
        if($codigo_destino_economico !== '') {
            $destino_economico = $codigo_destino_economico->destino_economico?->nombre ??
            'Destino ' . $codigo_destino_economico->codigo ?? '';
        }else{
            $destino_economico = '';
        }

        $interes_vigente = Interes::getInteresVigente();

        $documento = $sensible ? Censor::str($main_propietario->documento, -2) : $main_propietario->documento;
        $nombre_propietario = $sensible ? Censor::str($main_propietario->nombre_propietario) : $main_propietario->nombre_propietario;

        return [
            'id' => $predio->id,
            'codigo_catastro' => $predio->codigo_catastro,
            'total' => sprintf('%03d', $predio->total),
            'orden' => sprintf('%03d', $main_propietario->orden),
            'valor_avaluo' => $predio->latest_avaluo()->valor_avaluo ?? 0,
            'documento' => $documento,
            'nombre_propietario' => $nombre_propietario,
            'direccion' => $latest_info->direccion ?? '',
            'hectareas' => $latest_info->hectareas ?? '',
            'metros_cuadrados' => $latest_info->metros_cuadrados ?? '',
            'area_construida' => $latest_info->area_construida ?? '',
            'predio_tipo' => $latest_info->predio_tipo->nombre ?? '',
            'predio_tipo_codigo' => $sensible ? null : substr($predio->codigo_catastro, 0, 2) /* $latest_info->predio_tipo->codigo */,
            'destino_economico' => $destino_economico,
            'codigo_destino_economico' => $sensible ? null : $codigo_destino_economico->codigo ?? '',
            'interes_vigente' => $interes_vigente?->moratorio ?? 0,
            'descuento_vigente' => $liquidacion->descuento_incentivo,
            'liquidacion' => $liquidacion->toArray(),
            'factura_predials' => $predio->factura_predials(),
            'matricula_inmobiliaria' => $latest_info->matricula_inmobiliaria ?? '',
        ];
    }

    public static function show_on(string $codigo_catastro, $vigencia): array|null
    {
        $predio = self::firstWhere('codigo_catastro', $codigo_catastro);

        if ($predio === null) {
            return null;
        }

        $propietario = $predio->main_propietario_on($vigencia);
        $avaluo = $predio->avaluo_on($vigencia);
        $info = $predio->informacion_on($vigencia);

        if ($propietario === null || $avaluo === null || $info === null) {
            return null;
        }

        return [
            'id' => $predio->id,
            'codigo_catastro' => $predio->codigo_catastro,
            'total' => sprintf('%03d', $predio->total),
            'orden' => sprintf('%03d', $propietario->orden),
            'valor_avaluo' => $avaluo->valor_avaluo,
            'documento' => $propietario->documento,
            'nombre_propietario' => $propietario->nombre_propietario,
            'direccion' => $info->direccion,
            'hectareas' => $info->hectareas,
            'metros_cuadrados' => $info->metros_cuadrados,
            'area_construida' => $info->area_construida
        ];
    }
}
