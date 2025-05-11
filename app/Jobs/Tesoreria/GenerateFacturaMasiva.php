<?php

namespace App\Jobs\Tesoreria;

use App\Helpers\Tesoreria\Liquidacion;
use App\Models\Tesoreria\FacturaMasiva;
use App\Models\Tesoreria\Predio;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use ErrorException;
use Throwable;

class GenerateFacturaMasiva implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 10800;

    /**
     * Create a new job instance.
     */
    public function __construct(public FacturaMasiva $facturaMasiva, public $predios = null, public $now = null) {
        dd($predios);
    }

    /**
     * @return resource|false
     */
    private function create_csv($path)
    {
        dd($path);
        $csv = fopen($path . 'consulta.csv', 'w');

        if (! $csv) return false;

        fputcsv($csv, [
            'resolucion', 'predio_id', 'vigencia', 'valor_avaluo',
            'tasa_por_mil', 'predial', 'predial_descuento', 'bomberil',
            'ambiental', 'alumbrado', 'total_liquidacion', 'dias_mora',
            'predial_intereses', 'predial_descuento_intereses',
            'bomberil_intereses', 'bomberil_descuento_intereses',
            'ambiental_intereses', 'ambiental_descuento_intereses',
            'descuento_intereses', 'total_intereses'
        ]);

        return $csv;
    }

    /**
     * @param resource $csv
     */
    private function append_csv($csv, array $liquidacion, int $resolucion): void
    {
        foreach ($liquidacion['vigencias'] as $result) {
            fputcsv($csv, [
                $resolucion,
                $liquidacion['predio_id'],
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
        dd($this->facturaMasiva->path);
        $use_latest = $this->now === null;
        $this->now ??= now();

        $dir_path = 'factura_masivas/';
        Storage::createDirectory($dir_path);
        $path = Storage::path($dir_path);
        $filename = $use_latest
            ? 'factura_' . $this->now->format('Y-m-d\TH_i_s') . '.csv'
            : 'factura_' . now()->format('Y-m-d\TH_i_s') . '_at_' . $this->now->format('Y-m-d\TH_i_s') . '.csv';

        //$dir_path = 'factura_masivas/' . now()->toAtomString() . '/';
        /* $dir_path = 'factura_masivas/' . now()->format('Y-m-d\TH-i-s') . '-00-00/';
        
        Storage::createDirectory($dir_path);
        $path = Storage::path($dir_path); */

        $csv = $this->create_csv($path . $filename);

        if (! $csv) throw new ErrorException('No se pudo crear archivo CSV.');

        //$csv = $this->create_csv($path);

        if (! $csv) return;

        $resolucion = FacturaMasiva::where('id', '<', $this->facturaMasiva->id)
            ->where('last_resolucion', '<>', null)
            ->orderByDesc('id')
            ->first()?->last_resolucion ?? 1;

        $resoluciones_ids = [];

        if ($this->facturaMasiva->vigencias > 0) {
            $vigencias = [];

            for ($s = now()->year - $this->facturaMasiva->vigencias + 1, $y = 0; $y < $this->facturaMasiva->vigencias; $y++) {
                $vigencias[$y] = $y + $s;
            }
        } else {
            $vigencias = null;
        }

        $this->predios ??= Predio::lazy();

        $liquidador = new Liquidacion(force_descuento: false, force_intereses: true);

        foreach ($this->predios as $predio) {
            if ((! $this->facturaMasiva->rurales) && $predio->latest_informacion()->predio_tipo_id === 2) continue;
            if ((! $this->facturaMasiva->urbanos) && $predio->latest_informacion()->predio_tipo_id === 1) continue;

            $liquidador->liquidar($predio, $vigencias);
            $liquidacion = $liquidador->toArray();

            if ($liquidacion['total_liquidacion'] < $this->facturaMasiva->min_deuda) continue;

            if ($liquidacion !== null && count($liquidacion['vigencias']) > 0) {
                // Calculate Resolucion
                if (! isset($resoluciones_ids[$liquidacion['predio_id']])) {
                    $resoluciones_ids[$liquidacion['predio_id']] = $resolucion++;
                }

                // Save the liquidacion to a file
                $this->append_csv($csv, $liquidacion, $resolucion);
            }
        }

        fclose($csv);

        $this->facturaMasiva->update([
            'last_resolucion' => $resolucion,
            'processing' => false,
            'path' => $path
        ]);
    }
}
