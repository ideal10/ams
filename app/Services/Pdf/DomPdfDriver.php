<?php

namespace App\Services\Pdf;

use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use Spatie\LaravelPdf\Drivers\DomPdfDriver as BaseDomPdfDriver;
use Spatie\LaravelPdf\PdfOptions;

/**
 * spatie/laravel-pdf's dompdf driver with support for the fonts bundled in
 * resources/fonts.
 *
 * A template can load one of those fonts with an @font-face rule pointing at
 * the file's absolute path. dompdf needs two things the stock driver does
 * not give it: read access to resources/fonts (its chroot), and a writable
 * directory for the metrics it generates when it first registers a font. By
 * default that directory is dompdf's own lib/fonts inside vendor, which the
 * deploy image does not let the app write to.
 *
 * It also prints "Página X de Y" at the bottom right of every page of the
 * documents that ask for it with <meta name="pdf-page-numbers">: dompdf only
 * knows the page count once the whole document is laid out, so CSS
 * counter(pages) always renders 0.
 */
class DomPdfDriver extends BaseDomPdfDriver
{
    /** Distance of the page number from the right edge, in points (the documents' 30px margin). */
    private const float PAGE_NUMBER_RIGHT = 22.5;

    /** Distance of the page number's top from the bottom edge, in points (inside pdf.document.footer). */
    private const float PAGE_NUMBER_BOTTOM = 36.0;

    private const float PAGE_NUMBER_SIZE = 6.5;

    /** Muted text colour (#64748b), as dompdf's 0..1 RGB. */
    private const array PAGE_NUMBER_COLOR = [100 / 255, 116 / 255, 139 / 255];

    /**
     * @param  array{is_remote_enabled?: bool, chroot?: string|null}  $config
     */
    public function __construct(
        array $config,
        private readonly string $fontCachePath,
        private readonly string $bundledFontsPath,
    ) {
        parent::__construct($config);
    }

    protected function buildOptions(): Options
    {
        $options = parent::buildOptions();

        if (! is_dir($this->fontCachePath)) {
            mkdir($this->fontCachePath, 0775, true);
        }

        $options->setFontDir($this->fontCachePath);
        $options->setFontCache($this->fontCachePath);
        $options->setChroot([...$options->getChroot(), $this->bundledFontsPath]);

        return $options;
    }

    public function generatePdf(string $html, ?string $headerHtml, ?string $footerHtml, PdfOptions $options): string
    {
        $dompdf = $this->buildDompdf($html, $headerHtml, $footerHtml, $options);

        $dompdf->render();

        if (str_contains($html, '<meta name="pdf-page-numbers"')) {
            $this->addPageNumbers($dompdf);
        }

        return $dompdf->output();
    }

    private function addPageNumbers(Dompdf $dompdf): void
    {
        $dompdf->getCanvas()->page_script(function (int $pageNumber, int $pageCount, Canvas $canvas, FontMetrics $fontMetrics): void {
            $font = $fontMetrics->getFont('helvetica');
            $text = "Página {$pageNumber} de {$pageCount}";
            $width = $fontMetrics->getTextWidth($text, $font, self::PAGE_NUMBER_SIZE);

            $canvas->text(
                $canvas->get_width() - self::PAGE_NUMBER_RIGHT - $width,
                $canvas->get_height() - self::PAGE_NUMBER_BOTTOM,
                $text,
                $font,
                self::PAGE_NUMBER_SIZE,
                self::PAGE_NUMBER_COLOR,
            );
        });
    }
}
