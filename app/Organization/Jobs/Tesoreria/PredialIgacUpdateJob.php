<?php

namespace App\Organization\Jobs\Tesoreria;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use App\Organization\Models\Tesoreria\Predio;
use App\Organization\Models\Tesoreria\CodigoDestinoEconomico;
use App\Organization\Models\Tesoreria\PredialIgacUpdate;
use App\Organization\Models\Tesoreria\PredioEstrato;
use App\Organization\Models\Tesoreria\PredioTipo;
use Throwable;

class PredialIgacUpdateJob implements ShouldQueue
{
    use Dispatchable, Queueable, SerializesModels;

    public $timeout = 3600;

    private $predio_tipos;

    public function __construct(public PredialIgacUpdate $update)
    {}

    public function handle(): void
    {
        $this->update->processing = true;
        $this->update->save();

        $this->predio_tipos = PredioTipo::all();

        LazyCollection::make(fn () =>
            yield from $this->generate_lines($this->update->file)
        )->each(fn ($line, $i) => match ($this->update->type) {
            'r1' => $this->handle_r1($line, $i),
            'r2' => $this->handle_r2($line, $i)
        });

        // Done processing

        $this->update->processing = false;
        $this->update->finished_at = now();
        $this->update->save();

        // Storage::delete($this->file);
    }

    public function handle_r1($r1_line, $line): void
    {
        try {
            $r1_data = $this->parse_line_r1($r1_line);

            $detail = $this->update->predial_igac_update_details()->create(array_merge((array) $r1_data, ['line' => $line]));

            // Find or create Predio
            $predio = Predio::firstWhere(['codigo_catastro' => $r1_data->codigo_catastro]);

            if ($predio === null) {
                $predio = new Predio;
                $predio->codigo_catastro = $r1_data->codigo_catastro;
            }

            $predio->total = $r1_data->total;
            $predio->save();

            $propietario = $predio->propietarios()->firstWhere([
                ['orden', '', $r1_data->orden]
            ]);

            $predio->propietarios()->upsert([[
                'orden' => $r1_data->orden,
                'created_at' => $r1_data->vigencia,
                'nombre_propietario' => $r1_data->nombre_propietario,
                'tipo_documento' => $r1_data->tipo_documento,
                'documento' => $r1_data->documento
            ]], ['orden', 'created_at'], ['nombre_propietario', 'tipo_documento', 'documento']);

            if ($predio->informacions()->firstWhere('created_at', $r1_data->vigencia) === null) {
                // Find or create CodigoDestinoEconomico
                $codigo_destino_economico = CodigoDestinoEconomico::firstOrCreate([
                    'codigo' => $r1_data->codigo_destino_economico
                ]);

                $predio_tipo = $this->predio_tipos->firstWhere('codigo', $r1_data->tipo_predio);
                $predio_tipo ??= $this->predio_tipos->find(2); // Default to Urbano (2)

                // Create Predio Informacion
                $predio->informacions()->create([
                    'created_at' => $r1_data->vigencia,
                    'direccion' => $r1_data->direccion,
                    'hectareas' => $r1_data->hectareas,
                    'metros_cuadrados' => $r1_data->metros_cuadrados,
                    'area_construida' => $r1_data->area_construida,
                    'codigo_destino_economico_id' => $codigo_destino_economico->id,
                    'predio_tipo_id' => $predio_tipo->id
                ]);
            }

            if ($predio->avaluos()->firstWhere('vigencia', $r1_data->vigencia->year) === null) {
                // Create Predio Avaluo
                $predio->avaluos()->create([
                    'vigencia' => $r1_data->vigencia->year,
                    'valor_avaluo' => $r1_data->valor_avaluo
                ]);
            }
        } catch (Throwable $e) {
            if (! isset($detail)) {
                $detail = $this->update->predial_igac_update_details()->create(['line' => $line]);
            }
            $detail->update([
                'exception' => $e->getMessage()
            ]);
        }
    }

    public function handle_r2($r2_line, $line): void
    {
        $r2_data = $this->parse_line_r2($r2_line);

        $detail = $this->update->predial_igac_update_details()->create(array_merge((array) $r2_data, ['line' => $line]));

        // Find Predio
        $predio = Predio::where('codigo_catastro', $r2_data->codigo_catastro)
            ->where('total', $r2_data->total)
            ->first();

        if ($predio === null) {
            return;
        }

        $predio_estrato = PredioEstrato::firstOrFail('estrato', $r2_data->estrato);

        // Find and update latest informacion
        $predio->latest_informacion()
            ->predio_estrato()
            ->associate($predio_estrato);

        $predio_estrato = PredioEstrato::firstWhere('estrato', $r2_data->estrato);

        $info = $predio->latest_informacion();

        if ($predio->predio_tipo_id === 2 && $info !== null) {
            $info->update([
                'predio_estrato_id' => $predio_estrato?->id
            ]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->update->processing = false;
        $this->update->failed_at = now();
        $this->update->exception = $exception->getMessage();
        $this->update->save();
    }

    private function generate_lines(string $file)
    {
        $path = Storage::path($file);

        $handle = fopen($path, 'r');
        $i = 0;

        while (($line = fgets($handle)) !== false) {
            $line = mb_convert_encoding($line, 'UTF-8', 'Windows-1252'); // IGAC files arrive encoded in CP1252
            $line = rtrim($line, "\n\r");

            if (mb_strlen($line) !== 312 && mb_strlen($line) !== 297) {
                $this->update->predial_igac_update_details()->create([
                    'line' => $i,
                    'exception' => 'Invalid IGAC line, not 312 nor 297 characters long: (' . mb_strlen($line) . ')'
                ]);

                continue;
            }

            yield $line;

            $i++;
        }
    }

    /**
     * Parse a line of an 312-wide R1 IGAC file.
     */
    private function parse_line_r1(string $line): object
    {
        // codigo catastro
        $codigo_catastro = mb_substr($line, 5, 25);
        // tipo predio
        $tipo_predio = mb_substr($codigo_catastro, 0, 2);
        // orden
        $orden = (int) mb_substr($line, 31, 3);
        // total
        $total = (int) mb_substr($line, 34, 3);
        // nombre propietario
        $nombre_propietario = rtrim(mb_substr($line, 37, 100));
        // tipo documento
        $tipo_documento = mb_substr($line, 138, 1);
        // documento
        $documento = rtrim(mb_substr($line, 139, 12));
        // direccion
        $direccion = rtrim(mb_substr($line, 151, 100));
        // destino economico
        $codigo_destino_economico = mb_substr($line, 252, 1);
        // area terreno (11=hectareas, 4=metros cuadrados)
        $hectareas = (float) mb_substr($line, 253, 11);
        $metros_cuadrados = (float) mb_substr($line, 264, 4);
        // area construida
        $area_construida = (float) mb_substr($line, 268, 6);
        // valor avaluo
        $valor_avaluo = (float) mb_substr($line, 274, 15);
        // vigencia
        $vigencia = Carbon::createFromFormat('dmY', mb_substr($line, 289, 8))->startOfDay();

        return (object) [
            'codigo_catastro' => $codigo_catastro,
            'total' => $total,
            'orden' => $orden,
            'nombre_propietario' => $nombre_propietario,
            'tipo_documento' => $tipo_documento,
            'documento' => $documento,
            'direccion' => $direccion,
            'codigo_destino_economico' => $codigo_destino_economico,
            'hectareas' => $hectareas,
            'metros_cuadrados' => $metros_cuadrados,
            'area_construida' => $area_construida,
            'valor_avaluo' => $valor_avaluo,
            'vigencia' => $vigencia,
            'tipo_predio' => $tipo_predio
        ];
    }

    /**
     * Parse a line of an 312-wide R2 IGAC file.
     */
    private function parse_line_r2(string $line): object
    {
        // codigo catastro
        $codigo_catastro = mb_substr($line, 5, 25);
        // total
        $total = (int) mb_substr($line, 34, 3);
        // estrato
        $estrato = (int) mb_substr($line, 171, 1);

        return (object) [
            'codigo_catastro' => $codigo_catastro,
            'total' => $total,
            'estrato' => $estrato
        ];
    }
}
