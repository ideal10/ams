<?php

namespace App\Private\Jobs\Treasury;

use App\Private\Enums\Treasury\PropertyDataImportType;
use App\Private\Models\Treasury\PropertyDataImportResult;
use App\Private\Services\Treasury\PropertyDataImport\IgacLineParser;
use App\Private\Services\Treasury\PropertyDataImport\IgacMutationApplier;
use App\Private\Services\Treasury\PropertyDataImport\IgacR1Data;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProcessPropertyDataImport implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 10800;

    public int $uniqueFor = 10800;

    public int $tries = 1;

    public function __construct(public PropertyDataImportResult $importResult) {}

    public function uniqueId(): string
    {
        return (string) $this->importResult->getKey();
    }

    public function handle(IgacLineParser $parser, IgacMutationApplier $applier): void
    {
        $result = $this->importResult;
        $type = PropertyDataImportType::from($result->type);

        $result->forceFill(['status' => 'processing'])->save();

        $path = Storage::path($result->file);

        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException("No se pudo abrir el archivo: {$result->file}");
        }

        $lineNumber = 0;

        while (($line = fgets($handle)) !== false) {
            $lineNumber++;
            // IGAC files arrive encoded in CP1252.
            $line = rtrim(mb_convert_encoding($line, 'UTF-8', 'Windows-1252'), "\n\r");

            if ($line === '') {
                continue;
            }

            if (! in_array(mb_strlen($line), $type->lineWidths())) {
                $result->details()->create([
                    'line' => $lineNumber,
                    'exception' => 'Longitud de línea inválida: '.mb_strlen($line)
                        .' (esperado: '.implode('/', $type->lineWidths()).')',
                ]);

                continue;
            }

            $this->processLine($type, $line, $lineNumber, $parser, $applier);
        }

        fclose($handle);

        $hasErrors = $result->details()->whereNotNull('exception')->exists();

        $result->forceFill([
            'status' => $hasErrors ? 'completed_with_errors' : 'completed',
            'finished_at' => now(),
        ])->save();
    }

    protected function processLine(
        PropertyDataImportType $type,
        string $line,
        int $lineNumber,
        IgacLineParser $parser,
        IgacMutationApplier $applier,
    ): void {
        $detail = null;

        try {
            switch ($type) {
                case PropertyDataImportType::IGAC_R1:
                    $data = $parser->parseR1($line);
                    $detail = $this->importResult->details()->create(
                        $this->r1DetailAttributes($data, $lineNumber)
                    );
                    $applier->applyR1($data);
                    break;

                case PropertyDataImportType::IGAC_R2:
                    $data = $parser->parseR2($line);
                    $detail = $this->importResult->details()->create([
                        'line' => $lineNumber,
                        'cadastral_code' => $data->cadastral_code,
                        'owner_total' => $data->owner_total,
                        'stratum' => $data->stratum,
                    ]);
                    $applier->applyR2($data);
                    break;

                case PropertyDataImportType::IGAC_RES:
                    $data = $parser->parseRes($line);
                    $attributes = $data->payload !== null
                        ? $this->r1DetailAttributes($data->payload, $lineNumber)
                        : ['line' => $lineNumber, 'cadastral_code' => $data->cadastral_code, 'date' => $data->date];
                    $attributes['property_type'] = ($data->cancels ? 'C:' : 'I:').$data->resolution_number;
                    $detail = $this->importResult->details()->create($attributes);
                    $applier->applyRes($data);
                    break;
            }
        } catch (Throwable $e) {
            $detail ??= $this->importResult->details()->create(['line' => $lineNumber]);
            $detail->update(['exception' => $e->getMessage()]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function r1DetailAttributes(IgacR1Data $data, int $lineNumber): array
    {
        return [
            'line' => $lineNumber,
            'date' => $data->date,
            'cadastral_code' => $data->cadastral_code,
            'property_type' => $data->property_type_code,
            'owner_order' => $data->owner_order,
            'owner_total' => $data->owner_total,
            'owner_name' => $data->owner_name,
            'document_type' => $data->document_type,
            'document' => $data->document,
            'address' => $data->address,
            'economic_destination' => $data->economic_destination_code,
            'hectares' => $data->hectares,
            'square_meters' => $data->square_meters,
            'constructed_area' => $data->built_area,
            'appraisal_value' => $data->appraisal_value,
        ];
    }

    public function failed(?Throwable $exception): void
    {
        $this->importResult->forceFill([
            'status' => 'failed',
            'exception' => $exception?->getMessage(),
            'finished_at' => now(),
        ])->save();
    }
}
