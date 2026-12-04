<?php

namespace Tests\Private\Unit;

use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoiceDocuments;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use Closure;
use Illuminate\Support\Facades\Process;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class PersuasiveInvoicePdfConcatenationTest extends TestCase
{
    /**
     * Below qpdf's default --keep-files-open-threshold (200), so qpdf would
     * keep every input open unless the job tells it not to.
     */
    private const MANY_INPUTS = 150;

    private const LOW_OPEN_FILES_LIMIT = 64;

    private string $workDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workDir = sys_get_temp_dir().'/persuasive-concat-test-'.uniqid();
        mkdir($this->workDir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->workDir.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->workDir);

        parent::tearDown();
    }

    public function test_concatenation_keeps_every_page_in_order(): void
    {
        $pdfPaths = [
            $this->makePdf('a', ['Invoice 1']),
            $this->makePdf('b', ['Invoice 2 page 1', 'Invoice 2 page 2']),
            $this->makePdf('c', ['Invoice 3']),
        ];
        $outputPath = $this->workDir.'/bundle.pdf';

        $this->concatenate($this->makeJob(), $pdfPaths, $outputPath);

        $this->assertSame(4, $this->pageCount($outputPath));
        $this->assertFileDoesNotExist($outputPath.'.qpdf-arguments');

        $qdf = Process::run(['qpdf', '--qdf', '--object-streams=disable', $outputPath, '-'])->throw()->output();
        $this->assertLessThan(
            strpos($qdf, '(Invoice 3)'),
            strpos($qdf, '(Invoice 2 page 2)'),
        );
    }

    /**
     * FPDI wrapped every imported page in a Form XObject (twice, across its
     * chunked passes); qpdf must copy the page objects themselves.
     */
    public function test_concatenation_output_is_valid_and_does_not_wrap_pages_in_form_xobjects(): void
    {
        $pdfPaths = array_map(fn (int $i) => $this->makePdf("source-{$i}", ["Invoice {$i}"]), range(1, 5));
        $outputPath = $this->workDir.'/bundle.pdf';

        $this->concatenate($this->makeJob(), $pdfPaths, $outputPath);

        $this->assertTrue(Process::run(['qpdf', '--check', $outputPath])->successful());

        $qdf = Process::run(['qpdf', '--qdf', '--object-streams=disable', $outputPath, '-'])->throw()->output();
        $this->assertStringNotContainsString('/Subtype /Form', $qdf);
    }

    public function test_concatenation_handles_more_inputs_than_the_open_files_limit(): void
    {
        $pdfPaths = array_map(
            fn (int $i) => $this->makePdf("factura-persuasiva-{$i}", ["Invoice {$i}"]),
            range(1, self::MANY_INPUTS),
        );
        $outputPath = $this->workDir.'/bundle.pdf';
        $job = $this->makeJob();

        $this->withOpenFilesLimit(self::LOW_OPEN_FILES_LIMIT, fn () => $this->concatenate($job, $pdfPaths, $outputPath));

        $this->assertSame(self::MANY_INPUTS, $this->pageCount($outputPath));
    }

    public function test_zip_handles_more_files_than_the_open_files_limit(): void
    {
        $pdfPaths = array_map(
            fn (int $i) => $this->makePdf("factura-persuasiva-{$i}", ["Invoice {$i}"]),
            range(1, self::MANY_INPUTS),
        );
        $zipPath = $this->workDir.'/bundle.zip';
        $job = $this->makeJob();

        $this->withOpenFilesLimit(
            self::LOW_OPEN_FILES_LIMIT,
            fn () => (new ReflectionMethod($job, 'zipPdfs'))->invoke($job, $pdfPaths, $zipPath),
        );

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath));
        $this->assertSame(self::MANY_INPUTS, $zip->numFiles);
        $this->assertNotFalse($zip->locateName('factura-persuasiva-'.self::MANY_INPUTS.'.pdf'));
        $zip->close();
    }

    public function test_concatenation_failure_reports_qpdf_error_output(): void
    {
        $missingPath = $this->workDir.'/factura-persuasiva-404.pdf';
        $pdfPaths = [$this->makePdf('a', ['Invoice 1']), $missingPath];
        $outputPath = $this->workDir.'/bundle.pdf';

        try {
            $this->concatenate($this->makeJob(), $pdfPaths, $outputPath);
            $this->fail('Expected the concatenation to fail.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('No se pudo unir 2 PDFs en bundle.pdf con qpdf', $exception->getMessage());
            $this->assertStringContainsString($missingPath, $exception->getMessage());
        }

        $this->assertFileDoesNotExist($outputPath);
        $this->assertFileDoesNotExist($outputPath.'.qpdf-arguments');
    }

    public function test_concatenation_failure_reports_a_missing_qpdf_binary(): void
    {
        $job = $this->makeJob();
        $job->qpdfBinary = 'qpdf-not-installed';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('¿Está instalado qpdf?');

        $this->concatenate($job, [$this->makePdf('a', ['Invoice 1'])], $this->workDir.'/bundle.pdf');
    }

    private function makeJob(): GenerateMassPersuasiveInvoiceDocuments
    {
        return new GenerateMassPersuasiveInvoiceDocuments(new PersuasiveInvoiceGeneration);
    }

    /**
     * @param  string[]  $pdfPaths
     */
    private function concatenate(GenerateMassPersuasiveInvoiceDocuments $job, array $pdfPaths, string $outputPath): void
    {
        (new ReflectionMethod($job, 'concatenatePdfs'))->invoke($job, $pdfPaths, $outputPath);
    }

    /**
     * Runs the callback with a lowered soft RLIMIT_NOFILE, which child
     * processes such as qpdf inherit, restoring the previous limit after.
     */
    private function withOpenFilesLimit(int $limit, Closure $callback): void
    {
        if (! function_exists('posix_setrlimit')) {
            $this->markTestSkipped('The posix extension is required to lower the open files limit.');
        }

        $limits = posix_getrlimit();
        $hardLimit = $limits['hard openfiles'] === 'unlimited' ? POSIX_RLIMIT_INFINITY : (int) $limits['hard openfiles'];
        $softLimit = $limits['soft openfiles'] === 'unlimited' ? POSIX_RLIMIT_INFINITY : (int) $limits['soft openfiles'];

        $this->assertTrue(posix_setrlimit(POSIX_RLIMIT_NOFILE, $limit, $hardLimit));

        try {
            $callback();
        } finally {
            posix_setrlimit(POSIX_RLIMIT_NOFILE, $softLimit, $hardLimit);
        }
    }

    private function pageCount(string $pdfPath): int
    {
        return (int) trim(Process::run(['qpdf', '--show-npages', $pdfPath])->throw()->output());
    }

    /**
     * Writes a minimal PDF with one Helvetica text line per page.
     *
     * @param  string[]  $pageTexts
     */
    private function makePdf(string $name, array $pageTexts): string
    {
        $pageCount = count($pageTexts);
        $fontObject = 3 + 2 * $pageCount;
        $kids = implode(' ', array_map(fn (int $i) => (3 + 2 * $i).' 0 R', range(0, $pageCount - 1)));

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => "<< /Type /Pages /Kids [{$kids}] /Count {$pageCount} >>",
        ];

        foreach (array_values($pageTexts) as $index => $text) {
            $pageObject = 3 + 2 * $index;
            $content = "BT /F1 12 Tf 72 720 Td ({$text}) Tj ET";
            $objects[$pageObject] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents '.($pageObject + 1)." 0 R /Resources << /Font << /F1 {$fontObject} 0 R >> >> >>";
            $objects[$pageObject + 1] = '<< /Length '.strlen($content)." >>\nstream\n{$content}\nendstream";
        }

        $objects[$fontObject] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $number => $object) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$object}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= 'trailer'."\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        $path = $this->workDir."/{$name}.pdf";
        file_put_contents($path, $pdf);

        return $path;
    }
}
