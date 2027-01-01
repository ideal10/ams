<?php

namespace App\Office\Jobs\Treasury;

use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Exceptions\Treasury\PropertyTaxDebtOutOfRangeException;
use App\Office\Exports\Treasury\MassAccountStatementExport;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\LocalDate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class GenerateMassAccountStatements implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 10800;

    public int $uniqueFor = 10800;

    public int $tries = 1;

    public function __construct(public MassAccountStatementGeneration $massAccountStatementGeneration) {}

    public function uniqueId(): string
    {
        return $this->massAccountStatementGeneration->id;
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
        $batch = $this->massAccountStatementGeneration->refresh();

        activity('treasury')
            ->performedOn($batch)
            ->event('generated')
            ->withProperties([
                'source' => 'system',
                'state' => $batch->state,
                'total_count' => $batch->total_count,
                'processed_count' => $batch->processed_count,
            ])
            ->log('Mass account statement generation run');
    }

    private function generate(PropertyTaxDocumentGenerationService $documentService): void
    {
        $batch = $this->massAccountStatementGeneration;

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

        $log = [];
        $i = 0;
        $errors = 0;

        $query->lazy()->each(function (Property $property) use ($documentService, $batch, $filterYears, &$log, &$i, &$errors) {
            try {
                $statement = $documentService->generateAndPersistAccountStatementForProperty(
                    property: $property,
                    filter_years: $filterYears,
                    minimum_debt: $batch->minimum_debt !== null ? (float) $batch->minimum_debt : null,
                    maximum_debt: $batch->maximum_debt !== null ? (float) $batch->maximum_debt : null,
                );
                $statement->mass_account_statement_generation_id = $batch->id;
                $statement->save();

                $log[] = [
                    'type' => 'success',
                    'cadastral_code' => $property->cadastral_code,
                    'message' => 'Estado de cuenta generado correctamente',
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

        $exportPath = (new MassAccountStatementExport)->generate($batch);

        $batch->update([
            'state' => $errors === 0 ? 'completed' : 'completed_with_errors',
            'log_entries' => $log,
            'path' => $exportPath,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        $this->massAccountStatementGeneration->update(['state' => 'failed']);
    }
}
