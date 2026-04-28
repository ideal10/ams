<?php

namespace App\Jobs\Tesoreria;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Helpers\Tesoreria\Liquidacion;
use App\Models\Tesoreria\CarteraPredial;
use App\Models\Tesoreria\Predio;
use App\Models\Tesoreria\PredioInformacion;
use App\Models\Tesoreria\PredioPropietario;
use ErrorException;
use Throwable;

class GenerateCarteraPredial implements ShouldQueue
{
    use Dispatchable, Queueable, SerializesModels;

    public $timeout = 10800;

    public function __construct(public CarteraPredial $carteraPredial, public $predios = null, public $now = null) {}

    private function create_csv($path)
    {
        $csv = fopen($path, 'w');

        if (! $csv) return false;

        fputcsv($csv, [
            'predio_id', 'codigo_catastro', 'matricula_inmobiliaria', 'direccion', 'documento',
            'nombre_propietario', 'vigencia', 'valor_avaluo', 'tasa_por_mil',
            'predial', 'predial_descuento', 'bomberil', 'ambiental',
            'alumbrado', 'total_liquidacion', 'dias_mora', 'predial_intereses',
            'predial_descuento_intereses', 'bomberil_intereses',
            'bomberil_descuento_intereses', 'ambiental_intereses',
            'ambiental_descuento_intereses', 'descuento_intereses',
            'total_intereses'
        ]);

        return $csv;
    }

    private function append_csv($csv, array $liquidacion, Predio $predio, PredioInformacion $informacion, PredioPropietario $propietario): void
    {
        $propietarioDocumento = $propietario->documento !== null ? $propietario->documento : '';
        $propietarioNombre = $propietario->nombre_propietario !== null ? $propietario->nombre_propietario : '';

        foreach ($liquidacion['vigencias'] as $result) {
            if ($result['estatuto'] === null || $result['tasa_por_mil'] < 0) continue;

            fputcsv($csv, [
                $liquidacion['predio_id'],
                $predio->codigo_catastro,
                $informacion->matricula_inmobiliaria,
                $informacion->direccion,
                $propietarioDocumento,
                $propietarioNombre,
                $result['vigencia'],
                $result['valor_avaluo'],
                $result['tasa_por_mil'],
                $result['predial'],
                $result['predial_descuento'],
                $result['bomberil'],
                $result['ambiental'],
                $result['alumbrado'],
                $result['total_liquidacion'],
                $result['dias_mora'],
                $result['predial_intereses'],
                $result['predial_descuento_intereses'],
                $result['bomberil_intereses'],
                $result['bomberil_descuento_intereses'],
                $result['ambiental_intereses'],
                $result['ambiental_descuento_intereses'],
                $result['descuento_intereses'],
                $result['total_intereses']
            ]);
        }
    }

    public function handle(): void
    {
        $use_latest = $this->now === null;
        $this->now ??= now();

        $dir_path = 'cartera_predials/';
        Storage::createDirectory($dir_path);
        $path = Storage::path($dir_path);
        $filename = $use_latest
            ? 'cartera_' . $this->now->format('Y-m-d\TH_i_s') . '.csv'
            : 'cartera_' . now()->format('Y-m-d\TH_i_s') . '_at_' . $this->now->format('Y-m-d\TH_i_s') . '.csv';

        $csv = $this->create_csv($path . $filename);

        if (! $csv) throw new ErrorException('No se pudo crear archivo CSV.');

        $this->predios ??= Predio::with(['informacions.predio_tipo', 'informacions.codigo_destino_economico.destino_economico', 'propietarios', 'avaluos'])->lazyById(500);

        $liquidador = new Liquidacion(force_descuento: false, force_intereses: true, now: $this->now);

        foreach ($this->predios as $predio) {
            $informacion = $use_latest ? $predio->latest_informacion() : $predio->informacion_on($this->now);
            if ($informacion == null) {
                Log::warning('Predio sin informacion: ' . $predio->id);
                continue;
            }

            $propietario = $predio->main_propietario();
            if ($propietario == null) {
                Log::warning('Predio sin propietario: ' . $predio->id);
                continue;
            }

            if ((! $this->carteraPredial->rurales) && $informacion->predio_tipo_id === 2) continue;
            if ((! $this->carteraPredial->urbanos) && $informacion->predio_tipo_id === 1) continue;

            $liquidador->liquidar($predio, now: $this->now);
            $liquidacion = $liquidador->toArray();

            if ($liquidacion === null) continue;
            if (count($liquidacion['vigencias']) < 0) continue;
            if ($liquidacion['total_liquidacion'] < $this->carteraPredial->min_deuda) continue;

            // Save the liquidacion to a file
            $this->append_csv($csv, $liquidacion, $predio, $informacion, $propietario);
        }

        fclose($csv);

        $this->carteraPredial->processing = false;
        $this->carteraPredial->path = $dir_path . $filename;    // path trae la carpeta en la que se guardan los csv
                                                                // y el nombre del csv actual, usar la facade Storage
                                                                // para acceder al contenido del archivo
                                                                // mantener esta variable como tal
        $this->carteraPredial->save();
    }

    public function failed(?Throwable $exception): void
    {
        $this->carteraPredial->processing = false;
        $this->carteraPredial->failed_at = now();
        $this->carteraPredial->exception = $exception?->getMessage();
        $this->carteraPredial->save();
    }
}
