<?php

namespace App\Jobs\Tesoreria;

use App\Helpers\Tesoreria\Liquidacion;
use App\Models\Tesoreria\FacturaMasiva;
use App\Models\Tesoreria\Predio;
use App\Models\Tesoreria\PredioInformacion;
use App\Models\Tesoreria\PredioPropietario;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class GenerateCarteraPredial implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 10_000;

    /**
     * Create a new job instance.
     */
    public function __construct(public FacturaMasiva $facturaMasiva, public $predios = null) {}

    /**
     * @return resource|false
     */
    private function create_csv($path)
    {
        $csv = fopen($path . 'cartera.csv', 'w');

        if (! $csv) return false;

        fputcsv($csv, [
            'predio_id', 'codigo_catastro', 'direccion', 'documento',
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

    /**
     * @param resource $csv
     */
    private function append_csv($csv, array $liquidacion, Predio $predio, PredioInformacion $informacion, PredioPropietario $propietario): void
    {
        $propietarioDocumento = $propietario->documento !== null ? $propietario->documento : '';
        $propietarioNombre = $propietario->nombre_propietario !== null ? $propietario->nombre_propietario : '';

        foreach ($liquidacion['vigencias'] as $result) {
            fputcsv($csv, [
                $liquidacion['predio_id'],
                $predio->codigo_catastro,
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

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $dir_path = 'cartera_predials/' . now()->format('Y-m-d\TH_i_s') . '/';
        Storage::createDirectory('cartera_predials');
        Storage::createDirectory($dir_path);
        $path = Storage::path($dir_path);

        $csv = $this->create_csv($path);

        if (! $csv) return;

        if ($this->facturaMasiva->vigencias > 0) {
            $vigencias = [];

            for ($s = now()->year - $this->facturaMasiva->vigencias + 1, $y = 0;
                $y < $this->facturaMasiva->vigencias; $y++
            ) {
                $vigencias[$y] = $y + $s;
            }
        } else {
            $vigencias = null;
        }

        $this->predios ??= Predio::lazy()->where('cancelado', false);

        $liquidador = new Liquidacion(false);

        foreach ($this->predios as $predio) {
            $informacion = $predio->latest_informacion();
            if ($informacion == null) {
                Log::warning('Predio sin informacion: ' . $predio->id);
                continue;
            }

            $propietario = $predio->main_propietario();
            if ($propietario == null) {
                Log::warning('Predio sin propietario: ' . $predio->id);
                continue;
            }

            Log::warning(print_r([$informacion->predio_tipo_id, $this->facturaMasiva->rurales, $this->facturaMasiva->urbanos], true));

            if ((! $this->facturaMasiva->rurales) && $informacion->predio_tipo_id === 2) continue;
            if ((! $this->facturaMasiva->urbanos) && $informacion->predio_tipo_id === 1) continue;

            $liquidador->liquidar($predio, $vigencias);
            $liquidacion = $liquidador->toArray();

            if ($liquidacion['total_liquidacion'] < $this->facturaMasiva->min_deuda) continue;

            Log::warning(print_r($liquidacion['vigencias'], true));

            if ($liquidacion !== null && count($liquidacion['vigencias']) > 0) {
                // Save the liquidacion to a file
                $this->append_csv($csv, $liquidacion, $predio, $informacion, $propietario);
            }
        }

        fclose($csv);

        $this->facturaMasiva->update([
            'processing' => false,
            'path' => $path // path trae la carpeta en la que se guardan el csv y el pdf,
                            // mantener esta variable como tal y con un slash '/' al final
        ]);
    }
}
