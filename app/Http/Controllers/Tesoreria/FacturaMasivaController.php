<?php

namespace App\Http\Controllers\Tesoreria;

use App\Http\Controllers\Controller;
use App\Models\Tesoreria\FacturaMasiva;
use App\Models\Tesoreria\Predio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use App\Jobs\Tesoreria\GenerateFacturaMasiva;

class FacturaMasivaController extends Controller
{
    public function index()
    {
        return inertia('FacturaMasivas/Index', [
            'facturaMasivas' => FacturaMasiva::all()->map(function ($facturaMasiva) {
                return [
                    'id' => $facturaMasiva->id,
                    'min_deuda' => $facturaMasiva->min_deuda,
                    'last_resolucion' => $facturaMasiva->last_resolucion,
                    'processing' => $facturaMasiva->processing,
                    'created_at' => $facturaMasiva->created_at,
                    'state' => !$facturaMasiva->trashed()
                ];
            })
        ]);
    }

    public function create()
    {
        return inertia('FacturaMasivas/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'min_deuda' => ['required', 'numeric', 'gte:0'],
            'rurales' => ['required', 'boolean', 'accepted_if:urbanos,false'],
            'urbanos' => ['required', 'boolean', 'accepted_if:rurales,false']
        ]);

        try {
            $facturaMasiva = FacturaMasiva::create($validated);
            GenerateFacturaMasiva::dispatch($facturaMasiva);
            
            return to_route('tesoreria.factura_masivas.show', $facturaMasiva->id)
                ->with('success', 'Proceso de factura masiva iniciado');
                
        } catch (\Exception $e) {
            Log::error('Error al crear factura masiva: '.$e->getMessage());
            return back()->with('error', 'Error al iniciar el proceso');
        }
    }

    public function show(FacturaMasiva $facturaMasiva)
    {
        try {
            $resoluciones = $this->getResolucionesData($facturaMasiva);
            
            return inertia('FacturaMasivas/Show', [
                'facturaMasiva' => $facturaMasiva,
                'resolucions' => $resoluciones,
                'has_files' => $this->checkFilesExist($facturaMasiva)
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error al mostrar factura masiva: '.$e->getMessage());
            return back()->with('error', 'Error al cargar los datos');
        }
    }

    private function getResolucionesData(FacturaMasiva $facturaMasiva): ?array
    {
        $csvPath = $this->getStoragePath($facturaMasiva, 'cartera.csv');
        
        if (!Storage::disk('tenant')->exists($csvPath)) {
            return null;
        }

        $data = [];
        $stream = Storage::disk('tenant')->readStream($csvPath);
        fgetcsv($stream); // Skip header

        while (($row = fgetcsv($stream)) !== false) {
            $predio = Predio::find($row[1]);
            
            if (!$predio || !$predio->latest_informacion() || !$predio->main_propietario()) {
                continue;
            }

            $data[] = $this->formatResolucionData($row[0], $predio);
        }

        fclose($stream);
        return $data;
    }

    private function formatResolucionData(string $resolucion, Predio $predio): array
    {
        $propietario = $predio->main_propietario(true);
        $informacion = $predio->latest_informacion(true);

        return [
            'resolucion' => $resolucion,
            'id' => $predio->id,
            'codigo_catastro' => $predio->codigo_catastro,
            'documento' => $propietario->documento ?? '',
            'nombre_propietario' => $propietario->nombre_propietario ?? '',
            'direccion' => $informacion->direccion ?? '',
        ];
    }

    public function show_pdf(FacturaMasiva $facturaMasiva)
    {
        try {
            $pdfPath = $this->getStoragePath($facturaMasiva, 'consulta.pdf');
            
            if (!Storage::disk('tenant')->exists($pdfPath)) {
                $this->generatePdf($facturaMasiva);
            }

            return $this->downloadFile(
                $pdfPath,
                'consulta_'.$facturaMasiva->created_at->toDateString().'.pdf',
                'application/pdf'
            );
            
        } catch (\Exception $e) {
            Log::error('Error al mostrar PDF: '.$e->getMessage());
            return back()->with('error', 'Error al generar el PDF');
        }
    }

    private function generatePdf(FacturaMasiva $facturaMasiva): void
    {
        $url = $this->getServiceUrl();
        $csvPath = $this->getStoragePath($facturaMasiva, 'consulta.csv');
        $pdfPath = $this->getStoragePath($facturaMasiva, 'consulta.pdf');

        $response = Http::timeout(120)
            ->attach('input', Storage::disk('tenant')->get($csvPath), 'consulta.csv')
            ->post($url.'/ams-pdf-factura_masivas', [
                'date' => $facturaMasiva->created_at->toDateString()
            ]);

        if ($response->successful()) {
            Storage::disk('tenant')->put($pdfPath, $response->body());
        } else {
            throw new \RuntimeException('Error al generar PDF: '.$response->body());
        }
    }

    public function show_one_pdf(FacturaMasiva $facturaMasiva, int $resolucion)
    {
        try {
            $url = $this->getServiceUrl();
            $csvPath = $this->getStoragePath($facturaMasiva, 'cartera.csv');

            $response = Http::withHeaders(['Content-Type' => 'application/pdf'])
                ->get($url.'/ams-pdf-factura_masivas', [
                    'input' => Storage::disk('tenant')->path($csvPath),
                    'date' => $facturaMasiva->created_at->toDateString(),
                    'resolucion' => $resolucion
                ]);

            if (!$response->successful()) {
                throw new \RuntimeException('Error al generar PDF individual');
            }

            return $this->downloadFile(
                $response->body(),
                'cartera_'.$facturaMasiva->created_at->toDateString().'_'.$resolucion.'.pdf',
                'application/pdf',
                false
            );
            
        } catch (\Exception $e) {
            Log::error('Error al generar PDF individual: '.$e->getMessage());
            return back()->with('error', 'Error al generar el PDF');
        }
    }

    public function download_csv(FacturaMasiva $facturaMasiva)
    {
        try {
            $csvPath = $this->getStoragePath($facturaMasiva, 'cartera.csv');
            
            return $this->downloadFile(
                $csvPath,
                'cartera_'.$facturaMasiva->created_at->toDateString().'.csv',
                'text/csv'
            );
            
        } catch (\Exception $e) {
            Log::error('Error al descargar CSV: '.$e->getMessage());
            return back()->with('error', 'Error al descargar el archivo');
        }
    }

    private function getStoragePath(FacturaMasiva $facturaMasiva, string $filename): string
    {
        return $facturaMasiva->path.$filename;
    }

    private function getServiceUrl(): string
    {
        return app()->isLocal() 
            ? 'http://financiero.localhost' 
            : 'https://'.tenant()->id.'.ideal-10.com';
    }

    private function downloadFile(
        string $pathOrContent, 
        string $filename, 
        string $contentType,
        bool $isPath = true
    ) {
        $headers = [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename='.$filename,
            'Access-Control-Expose-Headers' => 'Content-Disposition',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0'
        ];

        return $isPath 
            ? response(Storage::disk('tenant')->get($pathOrContent), 200, $headers)
            : response($pathOrContent, 200, $headers);
    }

    private function checkFilesExist(FacturaMasiva $facturaMasiva): array
    {
        return [
            'csv' => Storage::disk('tenant')->exists($this->getStoragePath($facturaMasiva, 'cartera.csv')),
            'pdf' => Storage::disk('tenant')->exists($this->getStoragePath($facturaMasiva, 'consulta.pdf'))
        ];
    }
}
