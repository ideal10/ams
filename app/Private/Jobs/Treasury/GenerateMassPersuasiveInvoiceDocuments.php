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
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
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
 *
 * The combined PDF is assembled by the external `qpdf` CLI (installed in the
 * deploy `app` image and the dev image), which copies pages without
 * re-rendering or wrapping them, keeps PHP memory flat regardless of bundle
 * size, and is told not to hold every input open at once.
 */
class GenerateMassPersuasiveInvoiceDocuments implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const RUN_TIMEOUT_SECONDS = 10800;

    /**
     * Seconds qpdf may take to merge every invoice of the run into bundle.pdf.
     */
    private const CONCATENATION_TIMEOUT_SECONDS = 3600;

    public int $timeout = self::RUN_TIMEOUT_SECONDS;

    public int $uniqueFor = self::RUN_TIMEOUT_SECONDS;

    public int $tries = 1;

    /**
     * The qpdf executable; overridable so tests can exercise a missing binary.
     */
    public string $qpdfBinary = 'qpdf';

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

        $this->zipPdfs($pdfPaths, $disk->path($folder.'/bundle.zip'));

        foreach ($pdfPaths as $pdfAbsolute) {
            $disk->delete(str_replace($disk->path(''), '', $pdfAbsolute));
        }

        $batch->update([
            'documents_state' => $errors === 0 ? 'completed' : 'completed_with_errors',
            'folder' => $folder,
            'log_entries' => $log,
        ]);
    }

    /**
     * A MaxAttemptsExceededException here means a previous attempt's worker
     * died without reporting anything (PHP fatal errors are reported by
     * FailRunningJobOnFatalError instead), so say that rather than the
     * misleading "attempted too many times".
     */
    public function failed(Throwable $exception): void
    {
        $batch = $this->persuasiveInvoiceGeneration->refresh();

        $message = $exception instanceof MaxAttemptsExceededException
            ? sprintf(
                'El proceso que generaba los documentos terminó abruptamente tras procesar %d de %d facturas, '
                .'sin reportar un error (por ejemplo, el sistema operativo lo detuvo por falta de memoria o el servidor se reinició).',
                $batch->documents_processed_count ?? 0,
                $batch->persuasiveInvoices()->count(),
            )
            : $exception->getMessage();

        $batch->update([
            'documents_state' => 'failed',
            'documents_exception' => $message,
        ]);
    }

    /**
     * Concatenate the invoice PDFs into one file with qpdf.
     *
     * qpdf copies each page object into the output as-is, so pages are never
     * re-rendered nor wrapped in Form XObjects, and the work happens outside
     * PHP, so the worker's memory does not grow with the bundle. Two limits of
     * large runs are handled explicitly:
     *
     * - `--keep-files-open=n` makes qpdf open each input only while copying
     *   from it. Its default keeps every input open below
     *   `--keep-files-open-threshold` (200 files), which is already enough to
     *   exhaust a low `ulimit -n`.
     * - Paths are passed through an `@file` argument list instead of argv, so
     *   thousands of absolute paths cannot exceed the kernel's ARG_MAX.
     *
     * `--warning-exit-0` accepts output qpdf wrote despite recoverable input
     * damage; any real failure exits non-zero and is rethrown with qpdf's
     * stderr so `failed()` stores an actionable message.
     *
     * @param  string[]  $pdfPaths
     */
    private function concatenatePdfs(array $pdfPaths, string $outputPath): void
    {
        $argumentsPath = $outputPath.'.qpdf-arguments';

        file_put_contents($argumentsPath, implode("\n", [
            '--empty',
            '--keep-files-open=n',
            '--warning-exit-0',
            '--pages',
            ...$pdfPaths,
            '--',
            $outputPath,
        ])."\n");

        try {
            $result = Process::timeout(self::CONCATENATION_TIMEOUT_SECONDS)
                ->run([$this->qpdfBinary, '@'.$argumentsPath]);
        } finally {
            @unlink($argumentsPath);
        }

        if ($result->failed()) {
            @unlink($outputPath);

            $errorOutput = trim($result->errorOutput()) ?: trim($result->output()) ?: 'sin salida de error';
            $hint = $result->exitCode() === 127 ? ' ¿Está instalado qpdf?' : '';

            throw new RuntimeException(sprintf(
                'No se pudo unir %d PDFs en %s con qpdf (código de salida %s):%s %s',
                count($pdfPaths),
                basename($outputPath),
                $result->exitCode() ?? 'desconocido',
                $hint,
                $errorOutput,
            ));
        }
    }

    /**
     * Zip the individual invoice PDFs.
     *
     * `addFile` only records the path: libzip opens each source when `close()`
     * writes the archive and releases it before the next, so the number of
     * open descriptors does not grow with the number of files.
     *
     * @param  string[]  $pdfPaths
     */
    private function zipPdfs(array $pdfPaths, string $zipPath): void
    {
        $zip = new ZipArchive;
        $openResult = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($openResult !== true) {
            throw new RuntimeException("ZipArchive::open failed with code {$openResult}: {$zipPath}");
        }

        foreach ($pdfPaths as $pdfPath) {
            $zip->addFile($pdfPath, basename($pdfPath));
        }

        if (! $zip->close()) {
            throw new RuntimeException("ZipArchive::close failed ({$zip->getStatusString()}): {$zipPath}");
        }
    }
}
