<?php

namespace App\Office\Services\Mipg;

use Spatie\LaravelPdf\Enums\Format;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * The PDFs of the MIPG modules. They always render with dompdf: the document
 * kit prints its page numbers and repeats its header through it.
 */
final class MipgPdf
{
    /**
     * @param  string  $view  under `pdf.`
     * @param  array<string, mixed>  $data
     */
    public static function make(string $view, array $data, string $name, bool $isLandscape = false): PdfBuilder
    {
        $pdf = Pdf::view('pdf.'.$view, $data)->driver('dompdf')->format(Format::Letter)->name($name);

        return $isLandscape ? $pdf->landscape() : $pdf;
    }
}
