<?php

namespace App\Services\Pdf;

use Dompdf\Options;
use Spatie\LaravelPdf\Drivers\DomPdfDriver as BaseDomPdfDriver;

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
 */
class DomPdfDriver extends BaseDomPdfDriver
{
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
}
