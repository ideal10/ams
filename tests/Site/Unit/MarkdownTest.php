<?php

namespace Tests\Site\Unit;

use App\Site\Models\ProductModule;
use App\Site\Support\Markdown;
use Tests\TestCase;

class MarkdownTest extends TestCase
{
    public function test_it_strips_raw_html_and_unsafe_links(): void
    {
        $html = Markdown::render('**Hola** <script>alert(1)</script> [x](javascript:alert(1))');

        $this->assertStringContainsString('<strong>Hola</strong>', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertSame('', trim(Markdown::render(null)));
    }

    public function test_product_modules_render_through_it(): void
    {
        $this->assertSame(Markdown::render('# Título'), ProductModule::renderMarkdown('# Título'));
    }

    public function test_section_anchors_get_unique_ids_and_a_table_of_contents(): void
    {
        $result = Markdown::withSectionAnchors(Markdown::render("## 1. Objetivo\n\nA\n\n## 1. Objetivo\n\n## <em></em>"));

        $this->assertSame(['1-objetivo', '1-objetivo-2', 'seccion'], array_column($result['toc'], 'id'));
        $this->assertSame('1. Objetivo', $result['toc'][0]['title']);
        $this->assertStringContainsString('<h2 id="1-objetivo-2">1. Objetivo</h2>', $result['html']);
    }
}
