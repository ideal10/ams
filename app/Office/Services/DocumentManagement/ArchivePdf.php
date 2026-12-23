<?php

namespace App\Office\Services\DocumentManagement;

use Spatie\LaravelPdf\Enums\Format;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * The module's PDFs. They always render with dompdf: the document kit prints
 * its page numbers and repeats its header through it.
 */
final class ArchivePdf
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function make(string $view, array $data, string $name, bool $isLandscape = false): PdfBuilder
    {
        $pdf = Pdf::view('pdf.document-management.'.$view, $data)->driver('dompdf')->format(Format::Letter)->name($name);

        return $isLandscape ? $pdf->landscape() : $pdf;
    }
}
