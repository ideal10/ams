<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Services\Mipg\MipgPdf;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * The module's PDFs.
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
        return MipgPdf::make('document-management.'.$view, $data, $name, $isLandscape);
    }
}
