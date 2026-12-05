<?php

namespace Tests\Site\Feature;

use App\Site\Models\ProductModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductModuleShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_shows_the_module_and_its_position(): void
    {
        ProductModule::factory()->create(['name' => 'Presupuesto', 'order' => 1]);
        $treasury = ProductModule::factory()->create(['name' => 'Tesorería', 'content' => '## Qué incluye', 'order' => 2]);

        $this->get('/componentes/tesoreria')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ProductModules/Show')
                ->where('current.slug', $treasury->slug)
                ->where('position', 2)
                ->has('productModules', 2)
                ->where('renderedContent', "<h2>Qué incluye</h2>\n")
            );
    }

    public function test_an_unknown_slug_is_not_found(): void
    {
        $this->get('/componentes/no-existe')->assertNotFound();
    }

    public function test_raw_html_event_handlers_in_content_are_not_rendered(): void
    {
        $productModule = ProductModule::factory()->create(['content' => "# Título\n\n<img src=x onerror=alert(1)>"]);

        $this->get(route('site.product-modules.show', $productModule))
            ->assertOk()
            ->assertDontSee('onerror=alert(1)', false);
    }

    public function test_javascript_scheme_markdown_links_are_not_rendered(): void
    {
        $productModule = ProductModule::factory()->create(['content' => '[click me](javascript:alert(1))']);

        $this->get(route('site.product-modules.show', $productModule))
            ->assertOk()
            ->assertDontSee('javascript:alert(1)', false);
    }
}
