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
use Illuminate\Support\Facades\Log;

class GenerateFacturaMasiva implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 10800;

    public function __construct(
        public FacturaMasiva $facturaMasiva, 
        public ?iterable $predios = null
    ) {}

    public function handle(): void
    {
        try {
            $directory = $this->createOutputDirectory();
            $csvPath = $this->initializeCsvFile($directory);
            
            $resolucion = $this->getInitialResolucion();
            $vigencias = $this->prepareVigencias();
            
            $this->processPredios($directory, $csvPath, $resolucion, $vigencias);
            
            $this->markAsCompleted($directory, $resolucion);
            
        } catch (\Exception $e) {
            Log::error('Error en GenerateFacturaMasiva: '.$e->getMessage());
            $this->facturaMasiva->update(['processing' => false]);
            throw $e;
        }
    }

    private function createOutputDirectory(): string
    {
        $dirPath = 'factura_masivas/'.now()->format('Y-m-d\TH-i-s').'-00-00';
        
        if (!Storage::disk('tenant')->exists($dirPath)) {
            Storage::disk('tenant')->makeDirectory($dirPath);
        }
        
        return $dirPath;
    }

    private function initializeCsvFile(string $directory)
    {
        $csvPath = $directory.'/consulta.csv';
        $csv = fopen(Storage::disk('tenant')->path($csvPath), 'w');
        
        if (!$csv) {
            throw new \RuntimeException('No se pudo crear el archivo CSV');
        }
        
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

    private function getInitialResolucion(): int
    {
        return FacturaMasiva::where('id', '<', $this->facturaMasiva->id)
            ->whereNotNull('last_resolucion')
            ->orderByDesc('id')
            ->first()?->last_resolucion ?? 1;
    }

    private function prepareVigencias(): ?array
    {
        if ($this->facturaMasiva->vigencias <= 0) {
            return null;
        }

        $currentYear = now()->year;
        $vigencias = [];
        
        for ($i = 0; $i < $this->facturaMasiva->vigencias; $i++) {
            $vigencias[] = $currentYear - $this->facturaMasiva->vigencias + $i + 1;
        }
        
        return $vigencias;
    }

    private function processPredios($directory, $csv, int &$resolucion, ?array $vigencias): void
    {
        $this->predios ??= Predio::lazy();
        $liquidador = new Liquidacion(force_descuento: false, force_intereses: true);
        $resoluciones_ids = [];

        foreach ($this->predios as $predio) {
            if (!$this->shouldProcessPredio($predio)) {
                continue;
            }

            $liquidacion = $this->processLiquidacion($liquidador, $predio, $vigencias);
            
            if ($liquidacion && $this->meetsMinimumDebt($liquidacion)) {
                $this->appendToCsv($csv, $liquidacion, $resolucion, $resoluciones_ids);
            }
        }

        fclose($csv);
    }

    private function shouldProcessPredio(Predio $predio): bool
    {
        $tipoPredio = $predio->latest_informacion()->predio_tipo_id;
        
        return !(
            (!$this->facturaMasiva->rurales && $tipoPredio === 2) ||
            (!$this->facturaMasiva->urbanos && $tipoPredio === 1)
        );
    }

    private function processLiquidacion(Liquidacion $liquidador, Predio $predio, ?array $vigencias): ?array
    {
        $liquidador->liquidar($predio, $vigencias);
        $liquidacion = $liquidador->toArray();
        
        return (count($liquidacion['vigencias']) > 0) ? $liquidacion : null;
    }

    private function meetsMinimumDebt(array $liquidacion): bool
    {
        return $liquidacion['total_liquidacion'] >= $this->facturaMasiva->min_deuda;
    }

    private function appendToCsv($csv, array $liquidacion, int &$resolucion, array &$resoluciones_ids): void
    {
        if (!isset($resoluciones_ids[$liquidacion['predio_id']])) {
            $resoluciones_ids[$liquidacion['predio_id']] = $resolucion++;
        }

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

    private function markAsCompleted(string $directory, int $resolucion): void
    {
        $this->facturaMasiva->update([
            'last_resolucion' => $resolucion,
            'processing' => false,
            'path' => $directory
        ]);
    }
}