<?php

namespace App\Private\Jobs\Treasury;

use App\Private\Models\Treasury\PropertyTax\DocumentSetting;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use setasign\Fpdi\Fpdi;
use Spatie\LaravelPdf\Facades\Pdf;
use Throwable;
use ZipArchive;

/**
 * Renders the PDFs (individual files, combined PDF and ZIP) of the persuasive
 * invoices a finished generation already created.
 *
 * Kept apart from GenerateMassPersuasiveInvoices because rendering thousands of
 * PDFs is what exhausts the queue worker's memory; the user starts it on demand
 * once the generation has finished.
 */
class GenerateMassPersuasiveInvoiceDocuments implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const RUN_TIMEOUT_SECONDS = 10800;

    public int $timeout = self::RUN_TIMEOUT_SECONDS;

    public int $uniqueFor = self::RUN_TIMEOUT_SECONDS;

    public int $tries = 1;

    public int $concatenationChunkSize = 100;

    public function __construct(
        public PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration,
    ) {}

    public function uniqueId(): string
    {
        return $this->persuasiveInvoiceGeneration->id;
    }

    public function handle(): void
    {
        // Per-invoice logging would flood the audit trail; the run is recorded
        // once, on the batch, when it finishes.
        activity()->withoutLogging(fn () => $this->generate());

        $batch = $this->persuasiveInvoiceGeneration->refresh();

        activity('treasury')
            ->performedOn($batch)
            ->event('documents_generated')
            ->withProperties([
                'source' => 'system',
                'documents_state' => $batch->documents_state,
                'processed_count' => $batch->documents_processed_count,
            ])
            ->log('Mass persuasive invoice documents generation run');
    }

    private function generate(): void
    {
        $batch = $this->persuasiveInvoiceGeneration;
        $documentSettings = DocumentSetting::current();
        $disk = Storage::disk('local');
        $folder = $batch->folder ?? 'private/persuasive-invoices/'.$batch->id;

        $batch->update([
            'documents_state' => 'processing',
            'documents_processed_count' => 0,
            'documents_exception' => null,
        ]);

        $disk->makeDirectory($folder);

        $log = $batch->log_entries ?? [];
        $errors = 0;
        $pdfPaths = [];

        $batch->persuasiveInvoices()
            ->with(['property', 'assessments.details.conceptRate.concept', 'assessments.record'])
            ->orderBy('consecutive')
            ->lazy(50)
            ->each(function (PersuasiveInvoice $invoice) use ($batch, $folder, $disk, $documentSettings, &$log, &$errors, &$pdfPaths) {
                $property = $invoice->property;

                try {
                    $invoice->setRelation('generation', $batch);

                    $pdfAbsolute = $disk->path($folder."/factura-persuasiva-{$invoice->consecutive}.pdf");

                    Pdf::view('pdf.treasury.property-tax.PersuasiveInvoice', [
                        'invoice' => $invoice,
                        'property' => $property,
                        'latest_record' => $property?->latest_record,
                        'main_owner' => $property?->owners()->mainAsOf(max($invoice->years))->first(),
                        'owners' => $property?->owners()->newestFirst()->get(),
                        'documentSettings' => $documentSettings,
                    ])->driver('dompdf')->save($pdfAbsolute);

                    $pdfPaths[] = $pdfAbsolute;
                } catch (Throwable $e) {
                    $errors++;
                    $log[] = [
                        'type' => 'error',
                        'cadastral_code' => $property?->cadastral_code ?? "factura {$invoice->consecutive}",
                        'message' => 'No se pudo generar el PDF: '.$e->getMessage(),
                        'timestamp' => now()->toIso8601String(),
                    ];
                }

                $batch->increment('documents_processed_count');
            });

        if ($pdfPaths === []) {
            $batch->update([
                'documents_state' => 'failed',
                'documents_exception' => 'No se pudo generar ningún PDF.',
                'log_entries' => $log,
            ]);

            return;
        }

        $this->concatenatePdfs($pdfPaths, $disk->path($folder.'/bundle.pdf'));

        $zipAbsolute = $disk->path($folder.'/bundle.zip');
        $zip = new ZipArchive;
        $openResult = $zip->open($zipAbsolute, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($openResult !== true) {
            throw new RuntimeException("ZipArchive::open failed with code {$openResult}: {$zipAbsolute}");
        }

        foreach ($pdfPaths as $pdfAbsolute) {
            $zip->addFile($pdfAbsolute, basename($pdfAbsolute));
        }

        $zip->close();

        foreach ($pdfPaths as $pdfAbsolute) {
            $disk->delete(str_replace($disk->path(''), '', $pdfAbsolute));
        }

        $batch->update([
            'documents_state' => $errors === 0 ? 'completed' : 'completed_with_errors',
            'folder' => $folder,
            'log_entries' => $log,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        $this->persuasiveInvoiceGeneration->update([
            'documents_state' => 'failed',
            'documents_exception' => $exception->getMessage(),
        ]);
    }

    /**
     * Concatenate PDFs page-by-page via FPDI so dompdf never renders all invoices at once.
     *
     * Runs in two passes so no invoice page is ever re-imported as a page of an
     * already-merged document:
     *
     * 1. Source files are merged in small chunks, each chunk flushed to its own
     *    intermediate file on disk. Each source PDF is imported exactly once here.
     * 2. The intermediate files are merged once more into the final output, each
     *    imported exactly once.
     *
     * Every invoice therefore ends up nested exactly two Form XObjects deep,
     * regardless of how many chunks it took to get there. A single long-lived
     * Fpdi instance across all invoices, or re-feeding a chunk's own output back
     * into itself as a source page, would otherwise (a) keep a file handle open
     * per source PDF for the whole run, exhausting the process' file descriptor
     * limit on large batches, (b) accumulate every page of every invoice in
     * memory before the final Output() call, exhausting available memory, and/or
     * (c) wrap earlier chunks' pages in one more nested transparency-group Form
     * XObject per subsequent chunk, producing PDFs that only lenient readers
     * (e.g. Firefox) can open.
     *
     * @param  string[]  $pdfPaths
     */
    private function concatenatePdfs(array $pdfPaths, string $outputPath): void
    {
        $chunkPaths = [];
        $chunkIndex = 0;

        foreach (array_chunk($pdfPaths, $this->concatenationChunkSize) as $chunk) {
            $chunkIndex++;
            $fpdi = new Fpdi;

            foreach ($chunk as $pdfPath) {
                $this->importPdfPages($fpdi, $pdfPath);
            }

            $chunkOutput = $outputPath.'.part'.$chunkIndex;
            $fpdi->Output($chunkOutput, 'F');
            unset($fpdi);

            $chunkPaths[] = $chunkOutput;
            gc_collect_cycles();
        }

        if (count($chunkPaths) === 1) {
            rename($chunkPaths[0], $outputPath);

            return;
        }

        $fpdi = new Fpdi;

        foreach ($chunkPaths as $chunkPath) {
            $this->importPdfPages($fpdi, $chunkPath);
        }

        $fpdi->Output($outputPath, 'F');
        unset($fpdi);

        foreach ($chunkPaths as $chunkPath) {
            unlink($chunkPath);
        }
    }

    private function importPdfPages(Fpdi $fpdi, string $pdfPath): void
    {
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
}
