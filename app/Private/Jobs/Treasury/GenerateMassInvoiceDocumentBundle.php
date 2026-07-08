<?php

namespace App\Private\Jobs\Treasury;

use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Spatie\LaravelPdf\Facades\Pdf;
use Throwable;
use ZipArchive;

/**
 * Builds the legal-notification artifacts for a mass invoice generation:
 * one combined PDF (page-broken per invoice) and one ZIP of individual
 * invoice PDFs. Replaces v0.1 NotificacionesController::pdfResMasiva.
 *
 * An optional consecutive range limits the bundle (v0.1 "lote" behavior)
 * and bounds dompdf memory on very large generations.
 */
class GenerateMassInvoiceDocumentBundle implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 10800;

    public function __construct(
        public PersuasiveInvoiceGeneration $generation,
        public ?int $fromConsecutive = null,
        public ?int $toConsecutive = null,
    ) {}

    public function handle(): void
    {
        $this->generation->update(['bundle_state' => 'processing']);

        $invoices = Invoice::where('mass_invoice_generation_id', $this->generation->id)
            ->when($this->fromConsecutive, fn ($q) => $q->where('consecutive', '>=', $this->fromConsecutive))
            ->when($this->toConsecutive, fn ($q) => $q->where('consecutive', '<=', $this->toConsecutive))
            ->with('property', 'assessments.details.rate', 'assessments.record')
            ->orderBy('consecutive')
            ->get();

        $directory = storage_path('app/private/mass-invoices');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $entries = $invoices->map(fn (Invoice $invoice) => [
            'invoice' => $invoice,
            'property' => $invoice->property,
            'latest_record' => $invoice->property?->records()->latest()->first(),
            'main_owner' => $invoice->property?->owners()->main()->latest()->first(),
        ]);

        // ── Combined PDF ────────────────────────────────────────────────
        $pdfRelative = 'private/mass-invoices/'.$this->generation->id.'-bundle.pdf';
        Pdf::view('pdf.treasury.property-tax.InvoiceBundle', ['invoices' => $entries])
            ->driver('dompdf')
            ->save(storage_path('app/'.$pdfRelative));

        // ── ZIP of individual PDFs ──────────────────────────────────────
        $zipRelative = 'private/mass-invoices/'.$this->generation->id.'-bundle.zip';
        $zipPath = storage_path('app/'.$zipRelative);
        $zip = new ZipArchive;
        $openResult = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($openResult !== true) {
            throw new \RuntimeException("ZipArchive::open failed with code {$openResult}: {$zipPath}");
        }

        foreach ($entries as $entry) {
            $tmp = tempnam(sys_get_temp_dir(), 'inv');

            Pdf::view('pdf.treasury.property-tax.Invoice', $entry)
                ->driver('dompdf')
                ->save($tmp);

            $zip->addFromString(
                "factura-predial-{$entry['invoice']->consecutive}.pdf",
                file_get_contents($tmp)
            );

            @unlink($tmp);
        }

        $zip->close();

        $this->generation->update([
            'bundle_state' => 'completed',
            'pdf_bundle_path' => $pdfRelative,
            'zip_bundle_path' => $zipRelative,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->generation->update(['bundle_state' => 'failed']);
    }
}
