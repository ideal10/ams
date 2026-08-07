<?php

namespace Tests\Private\Unit;

use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoices;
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

        $job = new GenerateMassPersuasiveInvoices(new PersuasiveInvoiceGeneration);
        $job->concatenationChunkSize = 2;

        $method = new ReflectionMethod($job, 'concatenatePdfs');
        $method->invoke($job, $pdfPaths, $outputPath);

        $this->assertFileExists($outputPath);

        $reader = new Fpdi;
        $this->assertSame(5, $reader->setSourceFile($outputPath));
    }
}
