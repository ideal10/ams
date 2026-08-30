<?php

namespace Tests\Private\Unit;

use App\Private\Services\Treasury\PdfViewToWordExportService;
use Tests\TestCase;

class PdfViewToWordExportServiceTest extends TestCase
{
    public function test_from_view_returns_a_docx_response(): void
    {
        $service = new PdfViewToWordExportService;

        $response = $service->fromView(
            'tests.pdf-word-export-fixture',
            ['message' => 'Hola mundo'],
            'export-fixture.docx',
        );

        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            $response->headers->get('Content-Type'),
        );
        $this->assertStringContainsString(
            'attachment; filename="export-fixture.docx"',
            $response->headers->get('Content-Disposition'),
        );

        // .docx is a ZIP container: assert the response body starts with the ZIP local-file-header signature.
        $this->assertSame("PK\x03\x04", substr($response->getContent(), 0, 4));
    }
}
