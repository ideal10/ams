<?php

namespace App\Private\Services\Treasury;

use Illuminate\Http\Response as HttpResponse;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Html;

/**
 * Renders a Blade view to a real .docx via PhpWord, for document types that
 * offer a Word export alongside their PDF. Not persuasive-invoice-specific —
 * any Blade-rendered document can reuse this.
 */
class PdfViewToWordExportService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function fromView(string $view, array $data, string $filename): HttpResponse
    {
        $html = view($view, $data)->render();

        // <body> content only: PhpWord's HTML reader rejects head/style markup.
        $body = preg_match('/<body[^>]*>(.*)<\/body>/s', $html, $matches) ? $matches[1] : $html;

        // The reader parses via DOMDocument::loadXML, so void elements must be self-closed.
        $body = preg_replace('/<(br|hr|img)((?:[^>"\']|"[^"]*"|\'[^\']*\')*?)\s*\/?>/i', '<$1$2/>', $body);

        $document = new PhpWord;
        $section = $document->addSection();
        Html::addHtml($section, $body, fullHTML: false, preserveWhiteSpace: false);

        $temporary = tempnam(sys_get_temp_dir(), 'ams-word-export');
        IOFactory::createWriter($document, 'Word2007')->save($temporary);
        $contents = file_get_contents($temporary);
        unlink($temporary);

        return response($contents)
            ->header('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->header('Content-Disposition', "attachment; filename=\"{$filename}\"");
    }
}
