<?php

namespace Tests\Private\Unit;

use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoiceDocuments;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use ReflectionMethod;
use setasign\Fpdi\Fpdi;
use Tests\TestCase;

class PersuasiveInvoicePdfConcatenationTest extends TestCase
{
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

    /**
     * With chunkSize=2 and 5 source PDFs, concatenatePdfs must process 3 chunks
     * ([1,2], [3,4], [5]). The 3rd chunk needs to read the intermediate output
     * from chunk 2, which previously got deleted by the buggy same-path cleanup.
     */
    public function test_concatenation_survives_more_than_two_chunks(): void
    {
        $pdfPaths = [];
        for ($i = 1; $i <= 5; $i++) {
            $path = $this->workDir."/source-{$i}.pdf";
            $fpdi = new Fpdi;
            $fpdi->AddPage();
            $fpdi->SetFont('Helvetica');
            $fpdi->Cell(0, 10, "Page {$i}");
            $fpdi->Output($path, 'F');
            $pdfPaths[] = $path;
        }

        $outputPath = $this->workDir.'/bundle.pdf';

        $job = new GenerateMassPersuasiveInvoiceDocuments(new PersuasiveInvoiceGeneration);
        $job->concatenationChunkSize = 2;

        $method = new ReflectionMethod($job, 'concatenatePdfs');
        $method->invoke($job, $pdfPaths, $outputPath);

        $this->assertFileExists($outputPath);

        $reader = new Fpdi;
        $this->assertSame(5, $reader->setSourceFile($outputPath));
    }

    /**
     * Regression test for a bug where each chunk round re-imported the entire
     * previously-merged output as more source pages, nesting every earlier
     * chunk's pages in one more Form XObject per subsequent round. That made
     * bundle size (and required XObject nesting depth) grow roughly
     * quadratically with the number of chunk rounds, producing PDFs that only
     * lenient readers (e.g. Firefox) could open. With the fix, merging the
     * same sources in many small chunks vs. a single big chunk must produce
     * comparably sized output, since every source page is imported at most
     * twice (once per its own chunk, once in the final merge) regardless of
     * how many rounds there are.
     */
    public function test_concatenation_output_size_does_not_blow_up_with_more_chunks(): void
    {
        $sourceCount = 24;
        $pdfPaths = [];
        for ($i = 1; $i <= $sourceCount; $i++) {
            $path = $this->workDir."/source-{$i}.pdf";
            $fpdi = new Fpdi;
            $fpdi->AddPage();
            $fpdi->SetFont('Helvetica');
            $fpdi->Cell(0, 10, "Page {$i}");
            $fpdi->Output($path, 'F');
            $pdfPaths[] = $path;
        }

        $manyChunksOutput = $this->workDir.'/bundle-many-chunks.pdf';
        $job = new GenerateMassPersuasiveInvoiceDocuments(new PersuasiveInvoiceGeneration);
        $job->concatenationChunkSize = 1;
        (new ReflectionMethod($job, 'concatenatePdfs'))->invoke($job, $pdfPaths, $manyChunksOutput);

        $oneChunkOutput = $this->workDir.'/bundle-one-chunk.pdf';
        $job = new GenerateMassPersuasiveInvoiceDocuments(new PersuasiveInvoiceGeneration);
        $job->concatenationChunkSize = $sourceCount;
        (new ReflectionMethod($job, 'concatenatePdfs'))->invoke($job, $pdfPaths, $oneChunkOutput);

        $manyChunksSize = filesize($manyChunksOutput);
        $oneChunkSize = filesize($oneChunkOutput);

        // With the fix, splitting into chunkSize=1 (worst case: one round per
        // source) vs. a single chunk covering all sources stays within ~1.3x,
        // since every source page is imported at most twice regardless of
        // round count. The previous rolling-accumulation bug re-imported the
        // entire previous merge every round, growing output roughly
        // quadratically with round count (~3.7x at this source count).
        $this->assertLessThan(
            $oneChunkSize * 2.5,
            $manyChunksSize,
            'Splitting the same sources into many more chunks should not blow up output size; '.
            'a large jump indicates chunk rounds are re-nesting already-merged pages.'
        );

        $reader = new Fpdi;
        $this->assertSame($sourceCount, $reader->setSourceFile($manyChunksOutput));
    }
}
