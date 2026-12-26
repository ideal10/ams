<?php

namespace Tests\Office\Feature\Api\Financiero\Content;

use App\Models\FinancieroServicePrincipal;
use App\Site\Models\HelpModule;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TenantTestCase;

class HelpControllerTest extends TenantTestCase
{
    private HelpModule $contabilidad;

    private HelpModule $tesoreria;

    private HelpModule $general;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://ideal-10.com']);
        Sanctum::actingAs(FinancieroServicePrincipal::factory()->create(['tenant_id' => $this->tenant->id]), ['content:read'], 'financiero_service');

        $this->contabilidad = HelpModule::create(['name' => 'Contabilidad', 'financiero_module_id' => 1]);
        $this->tesoreria = HelpModule::create(['name' => 'Tesorería', 'financiero_module_id' => 4]);
        $this->general = HelpModule::create(['name' => 'General']);

        $this->contabilidad->articles()->create(['title' => 'Crear un comprobante', 'content' => 'Abre **Comprobantes**.', 'published' => true]);
        $this->contabilidad->articles()->create(['title' => 'Borrador pendiente', 'content' => 'Aún no.', 'published' => false]);
        $this->tesoreria->articles()->create(['title' => 'Registrar un recaudo', 'content' => 'Recibo de caja.', 'published' => true]);
        $this->general->articles()->create(['title' => 'Cambiar la contraseña', 'content' => 'Menú del usuario.', 'published' => true]);
    }

    private function api(string $uri): TestResponse
    {
        return $this->getJson($uri);
    }

    public function test_modules_list_only_published_articles_in_order(): void
    {
        $this->api('/office/api/financiero/content/help/modules')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Contabilidad')
            ->assertJsonPath('data.0.financieroModuleId', 1)
            ->assertJsonPath('data.0.articles', [['title' => 'Crear un comprobante', 'slug' => 'crear-un-comprobante']])
            ->assertJsonCount(3, 'data');
    }

    public function test_modules_without_published_articles_are_left_out(): void
    {
        HelpModule::create(['name' => 'Almacén', 'financiero_module_id' => 5])->articles()->create(['title' => 'Entradas']);

        $this->api('/office/api/financiero/content/help/modules')->assertJsonCount(3, 'data')->assertJsonMissing(['name' => 'Almacén']);
    }

    public function test_the_users_modules_limit_what_is_listed_and_general_help_is_always_there(): void
    {
        $this->api('/office/api/financiero/content/help/modules?financiero_modules=4')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Tesorería')
            ->assertJsonPath('data.1.name', 'General');

        $this->api('/office/api/financiero/content/help/modules?financiero_modules=')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'General');
    }

    public function test_an_article_is_served_as_html_with_absolute_image_urls(): void
    {
        $article = $this->contabilidad->articles()->create([
            'title' => 'Con imagen',
            'content' => "![paso](/storage/help-articles/paso.png)\n\n<script>alert(1)</script>",
            'published' => true,
        ]);

        $html = $this->api('/office/api/financiero/content/help/articles/'.$article->slug)
            ->assertOk()
            ->assertJsonPath('data.title', 'Con imagen')
            ->assertJsonPath('data.module.name', 'Contabilidad')
            ->json('data.html');

        $this->assertStringContainsString('src="https://ideal-10.com/storage/help-articles/paso.png"', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function test_drafts_and_other_users_modules_are_not_found(): void
    {
        $this->api('/office/api/financiero/content/help/articles/borrador-pendiente')->assertNotFound()->assertJsonStructure(['message']);
        $this->api('/office/api/financiero/content/help/articles/no-existe')->assertNotFound();
        $this->api('/office/api/financiero/content/help/articles/crear-un-comprobante?financiero_modules=4')->assertNotFound();
        $this->api('/office/api/financiero/content/help/articles/crear-un-comprobante?financiero_modules=1,4')->assertOk();
        $this->api('/office/api/financiero/content/help/articles/cambiar-la-contrasena?financiero_modules=')->assertOk();
    }

    public function test_search_matches_titles_and_text_of_published_articles(): void
    {
        $this->api('/office/api/financiero/content/help/search?q=recibo')
            ->assertOk()
            ->assertJsonPath('data', [[
                'title' => 'Registrar un recaudo',
                'slug' => 'registrar-un-recaudo',
                'module' => ['id' => $this->tesoreria->id, 'name' => 'Tesorería', 'financieroModuleId' => 4],
            ]]);

        $this->api('/office/api/financiero/content/help/search?q=pendiente')->assertJsonCount(0, 'data');
        $this->api('/office/api/financiero/content/help/search?q=recibo&financiero_modules=1')->assertJsonCount(0, 'data');
    }

    public function test_search_lists_title_matches_first_and_ignores_short_terms(): void
    {
        $this->contabilidad->articles()->create(['title' => 'Cierre', 'content' => 'Revisa cada comprobante.', 'published' => true]);

        $this->api('/office/api/financiero/content/help/search?q=comprobante')
            ->assertJsonPath('data.0.title', 'Crear un comprobante')
            ->assertJsonPath('data.1.title', 'Cierre');

        $this->api('/office/api/financiero/content/help/search?q=c')->assertJsonCount(0, 'data');
    }

    public function test_search_treats_wildcards_literally(): void
    {
        $this->api('/office/api/financiero/content/help/search?q=%25%25')->assertJsonCount(0, 'data');
    }
}
