<?php

namespace App\Office\Services\Mipg\DocumentManagement;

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
     * The files an inventory lists at most: dompdf takes some 0.5 MB for each
     * one, and a request has 512 MB.
     */
    public const int MAX_FILES = 500;

    /**
     * @param  array<string, mixed>  $data
     */
    public static function make(string $view, array $data, string $name, bool $isLandscape = false): PdfBuilder
    {
        $pdf = Pdf::view('pdf.document-management.'.$view, $data)->driver('dompdf')->format(Format::Letter)->name($name);

        return $isLandscape ? $pdf->landscape() : $pdf;
    }
}
