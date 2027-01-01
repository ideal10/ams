<?php

namespace App\Office\Jobs\Treasury;

use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Exceptions\Treasury\PropertyTaxDebtOutOfRangeException;
use App\Office\Exports\Treasury\MassPersuasiveInvoiceExport;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\LocalDate;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateMassPersuasiveInvoices implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const RUN_TIMEOUT_SECONDS = 10800;

    public int $timeout = self::RUN_TIMEOUT_SECONDS;

    public int $uniqueFor = self::RUN_TIMEOUT_SECONDS;

    public int $tries = 1;

    public function __construct(
        public PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration,
        public ?CarbonInterface $now = null,
    ) {}

    public function uniqueId(): string
    {
        return $this->persuasiveInvoiceGeneration->id;
    }

    public function handle(PropertyTaxDocumentGenerationService $documentService): void
    {
        // Per-row logging would flood the audit trail; the run is recorded
        // once, on the batch, when it finishes.
        activity()->withoutLogging(fn () => $this->generate($documentService));

        $this->logRunSummary();
    }

    private function logRunSummary(): void
    {
        $batch = $this->persuasiveInvoiceGeneration->refresh();

        activity('treasury')
            ->performedOn($batch)
            ->event('generated')
            ->withProperties([
                'source' => 'system',
                'state' => $batch->state,
                'total_count' => $batch->total_count,
                'processed_count' => $batch->processed_count,
            ])
            ->log('Mass persuasive invoice generation run');
    }

    private function generate(PropertyTaxDocumentGenerationService $documentService): void
    {
        $batch = $this->persuasiveInvoiceGeneration;
        $now = $this->now ?? $batch->created_at;
        $disk = Storage::disk('local');

        $query = Property::query()
            ->when($batch->property_type_ids, fn ($q) => $q->whereHas(
                'records',
                fn ($q) => $q->whereIn('property_type_id', $batch->property_type_ids)
            ));

        $total = $query->count();
        $batch->update(['state' => 'processing', 'total_count' => $total, 'processed_count' => 0, 'log_entries' => []]);

        $filterYears = ($batch->from_year || $batch->to_year)
            ? range((int) ($batch->from_year ?? 2000), (int) ($batch->to_year ?? LocalDate::at()->year))
            : null;

        $folder = 'private/persuasive-invoices/'.$batch->id;
        $disk->makeDirectory($folder);

        $log = [];
        $i = 0;
        $errors = 0;
        $isFirst = true;
        $created = 0;

        $query->lazy()->each(function (Property $property) use (
            $documentService, $batch, $filterYears, $now,
            &$log, &$i, &$errors, &$isFirst, &$created
        ) {
            try {
                $persuasiveInvoice = $documentService->generatePersuasiveInvoiceForProperty(
                    property: $property,
                    batch: $batch,
                    filter_years: $filterYears,
                    minimum_debt: $batch->minimum_debt !== null ? (float) $batch->minimum_debt : null,
                    maximum_debt: $batch->maximum_debt !== null ? (float) $batch->maximum_debt : null,
                    now: $now,
                    floor: $isFirst ? $batch->from_consecutive : null,
                );

                $isFirst = false;

                $persuasiveInvoice->created_at = $batch->created_at;
                $persuasiveInvoice->save();
                $created++;

                $log[] = [
                    'type' => 'success',
                    'cadastral_code' => $property->cadastral_code,
                    'message' => 'Factura persuasiva generada correctamente',
                    'timestamp' => now()->toIso8601String(),
                ];
            } catch (PropertyTaxDebtOutOfRangeException $e) {
                $log[] = [
                    'type' => 'skipped',
                    'cadastral_code' => $property->cadastral_code,
                    'message' => $e->getMessage(),
                    'timestamp' => now()->toIso8601String(),
                ];
            } catch (PropertyTaxCalculationException $e) {
                $errors++;
                $log[] = [
                    'type' => 'error',
                    'cadastral_code' => $property->cadastral_code,
                    'message' => $e->getMessage(),
                    'timestamp' => now()->toIso8601String(),
                ];
            } catch (Throwable $e) {
                $errors++;
                $log[] = [
                    'type' => 'error',
                    'cadastral_code' => $property->cadastral_code,
                    'message' => $e->getMessage(),
                    'timestamp' => now()->toIso8601String(),
                ];
            }

            $i++;
            $batch->increment('processed_count');

            if ($i % 10 === 0) {
                $batch->update(['log_entries' => $log]);
            }
        });

        $savedFolder = null;

        if ($created > 0) {
            (new MassPersuasiveInvoiceExport)->generate($batch);

            $savedFolder = $folder;
        }

        $batch->update([
            'state' => $errors === 0 ? 'completed' : 'completed_with_errors',
            'log_entries' => $log,
            'folder' => $savedFolder,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        $this->persuasiveInvoiceGeneration->update([
            'state' => 'failed',
            'exception' => $exception->getMessage(),
        ]);
    }
}
