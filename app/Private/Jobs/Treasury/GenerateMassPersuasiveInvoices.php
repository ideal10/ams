<?php

namespace App\Private\Jobs\Treasury;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Exceptions\Treasury\PropertyTaxDebtOutOfRangeException;
use App\Private\Exports\Treasury\MassPersuasiveInvoiceExport;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Private\Services\Financiero\Treasury\FinancieroTreasuryParameters;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use Spatie\LaravelPdf\Facades\Pdf;
use Throwable;
use ZipArchive;

class GenerateMassPersuasiveInvoices implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const RUN_TIMEOUT_SECONDS = 10800;

    public int $timeout = self::RUN_TIMEOUT_SECONDS;

    public int $uniqueFor = self::RUN_TIMEOUT_SECONDS;

    public int $concatenationChunkSize = 50;

    public function __construct(
        public PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration,
        public ?CarbonInterface $now = null,
    ) {}

    public function uniqueId(): string
    {
        return $this->persuasiveInvoiceGeneration->id;
    }

    public function handle(PropertyTaxDocumentGenerationService $documentService, FinancieroTreasuryParameters $financieroParameters): void
    {
        $financiero = $financieroParameters->get();
        $batch = $this->persuasiveInvoiceGeneration;
        $now = $this->now ?? now();
        $disk = Storage::disk('local');

        $query = Property::query()
            ->when($batch->property_type_ids, fn ($q) => $q->whereHas(
                'records',
                fn ($q) => $q->whereIn('property_type_id', $batch->property_type_ids)
            ));

        $total = $query->count();
        $batch->update(['state' => 'processing', 'total_count' => $total, 'processed_count' => 0, 'log_entries' => []]);

        $filterYears = ($batch->from_year || $batch->to_year)
            ? range((int) ($batch->from_year ?? 2000), (int) ($batch->to_year ?? now()->year))
            : null;

        $folder = 'private/persuasive-invoices/'.$batch->id;
        $disk->makeDirectory($folder);

        $log = [];
        $i = 0;
        $errors = 0;
        $consecutiveCounter = ($batch->from_consecutive ?? 1) - 1;
        $pdfPaths = [];

        $query->lazy()->each(function (Property $property) use (
            $documentService, $batch, $filterYears, $folder, $disk, $financiero, $now,
            &$log, &$i, &$errors, &$consecutiveCounter, &$pdfPaths
        ) {
            try {
                $consecutiveCounter++;

                $persuasiveInvoice = $documentService->generatePersuasiveInvoiceForProperty(
                    property: $property,
                    consecutive: $consecutiveCounter,
                    batch: $batch,
                    filter_years: $filterYears,
                    minimum_debt: $batch->minimum_debt !== null ? (float) $batch->minimum_debt : null,
                    maximum_debt: $batch->maximum_debt !== null ? (float) $batch->maximum_debt : null,
                    now: $now,
                );

                $persuasiveInvoice->persuasive_invoice_generation_id = $batch->id;
                $persuasiveInvoice->created_at = $now;
                $persuasiveInvoice->save();

                $entry = [
                    'invoice' => $persuasiveInvoice,
                    'property' => $persuasiveInvoice->property,
                    'latest_record' => $persuasiveInvoice->property?->records()->latest()->first(),
                    'main_owner' => $persuasiveInvoice->property?->owners()->main()->latest()->first(),
                    'owners' => $persuasiveInvoice->property?->owners()->latest()->get(),
                    'financiero' => $financiero,
                ];

                $pdfRelative = $folder."/factura-persuasiva-{$persuasiveInvoice->consecutive}.pdf";
                $pdfAbsolute = $disk->path($pdfRelative);
                Pdf::view('pdf.treasury.property-tax.PersuasiveInvoice', $entry)->driver('dompdf')->save($pdfAbsolute);
                $pdfPaths[] = $pdfAbsolute;

                $log[] = [
                    'type' => 'success',
                    'cadastral_code' => $property->cadastral_code,
                    'message' => 'Factura persuasiva generada correctamente',
                    'timestamp' => now()->toIso8601String(),
                ];
            } catch (PropertyTaxDebtOutOfRangeException $e) {
                $consecutiveCounter--;
                $log[] = [
                    'type' => 'skipped',
                    'cadastral_code' => $property->cadastral_code,
                    'message' => $e->getMessage(),
                    'timestamp' => now()->toIso8601String(),
                ];
            } catch (PropertyTaxCalculationException $e) {
                $consecutiveCounter--;
                $errors++;
                $log[] = [
                    'type' => 'error',
                    'cadastral_code' => $property->cadastral_code,
                    'message' => $e->getMessage(),
                    'timestamp' => now()->toIso8601String(),
                ];
            } catch (Throwable $e) {
                $consecutiveCounter--;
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

        if (! empty($pdfPaths)) {
            $bundleAbsolute = $disk->path($folder.'/bundle.pdf');
            $this->concatenatePdfs($pdfPaths, $bundleAbsolute);

            $zipAbsolute = $disk->path($folder.'/bundle.zip');
            $zip = new ZipArchive;
            $openResult = $zip->open($zipAbsolute, ZipArchive::CREATE | ZipArchive::OVERWRITE);

            if ($openResult !== true) {
                throw new \RuntimeException("ZipArchive::open failed with code {$openResult}: {$zipAbsolute}");
            }

            foreach ($pdfPaths as $pdfAbsolute) {
                $zip->addFile($pdfAbsolute, basename($pdfAbsolute));
            }

            $zip->close();

            foreach ($pdfPaths as $pdfAbsolute) {
                $disk->delete(str_replace($disk->path(''), '', $pdfAbsolute));
            }

            (new MassPersuasiveInvoiceExport)->generate($batch);

            $savedFolder = $folder;
        }

        $batch->update([
            'state' => $errors === 0 ? 'completed' : 'failed',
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

    /**
     * Concatenate PDFs page-by-page via FPDI so dompdf never renders all invoices at once.
     *
     * Source files are merged in small chunks, each chunk flushed to a fresh
     * intermediate file on disk before the next chunk starts. A single long-lived
     * Fpdi instance would otherwise (a) keep a file handle open per source PDF for
     * the whole run, exhausting the process' file descriptor limit on large
     * batches, and (b) accumulate every page of every invoice in memory before the
     * final Output() call, exhausting available memory.
     *
     * @param  string[]  $pdfPaths
     */
    private function concatenatePdfs(array $pdfPaths, string $outputPath): void
    {
        $chunkSize = $this->concatenationChunkSize;
        $previousOutput = null;
        $chunkIndex = 0;

        foreach (array_chunk($pdfPaths, $chunkSize) as $chunk) {
            $chunkIndex++;
            $fpdi = new Fpdi;

            if ($previousOutput !== null) {
                $chunk = [$previousOutput, ...$chunk];
            }

            foreach ($chunk as $pdfPath) {
                $pageCount = $fpdi->setSourceFile($pdfPath);

                for ($page = 1; $page <= $pageCount; $page++) {
                    $template = $fpdi->importPage($page);
                    $size = $fpdi->getTemplateSize($template);

                    $fpdi->AddPage(
                        ($size['width'] > $size['height']) ? 'L' : 'P',
                        [$size['width'], $size['height']]
                    );

                    $fpdi->useTemplate($template);
                }
            }

            $chunkOutput = $outputPath.'.part'.$chunkIndex;
            $fpdi->Output($chunkOutput, 'F');
            unset($fpdi);

            if ($previousOutput !== null) {
                unlink($previousOutput);
            }

            $previousOutput = $chunkOutput;
            gc_collect_cycles();
        }

        rename($previousOutput, $outputPath);
    }
}
