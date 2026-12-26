<?php

namespace Tests\Office\Feature\Api\Financiero\Content;

use App\Models\FinancieroServicePrincipal;
use App\Site\Models\Publication;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TenantTestCase;

/**
 * The general publications Financiero reads for its home page through the bridge.
 */
class PublicationControllerTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://ideal-10.com', 'app.user_timezone' => 'America/Bogota']);
        // 11 p.m. in Bogotá is already December 16 in UTC.
        $this->travelTo(Carbon::parse('2026-12-15 23:00', 'America/Bogota'));
        Sanctum::actingAs(FinancieroServicePrincipal::factory()->create(['tenant_id' => $this->tenant->id]), ['content:read'], 'financiero_service');
    }

    private function api(string $uri): TestResponse
    {
        return $this->getJson($uri);
    }

    public function test_only_active_publications_are_listed_newest_first(): void
    {
        Publication::create(['title' => 'Antigua', 'starts_on' => '2026-12-01']);
        Publication::create(['title' => 'Termina hoy', 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-15', 'importance' => 'urgent']);
        Publication::create(['title' => 'Empieza hoy', 'starts_on' => '2026-12-15']);
        Publication::create(['title' => 'Empieza mañana', 'starts_on' => '2026-12-16']);
        Publication::create(['title' => 'Venció ayer', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-14']);

        $this->api('/office/api/financiero/content/publications')
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Empieza hoy', 'Termina hoy', 'Antigua'])
            ->assertJsonPath('data.1.importance', 'urgent')
            ->assertJsonPath('data.1.endsOn', '2026-12-15')
            ->assertJsonPath('data.2.endsOn', null);
    }

    public function test_a_publication_is_served_with_absolute_image_addresses(): void
    {
        $publication = Publication::create([
            'title' => 'Cierre',
            'starts_on' => '2026-12-15',
            'image' => 'publications/covers/cierre.jpg',
            'link' => 'https://ideal-10.com/cierre',
            'content' => "**Atención**\n\n![Paso](/storage/publications/paso.png)\n\n<script>alert(1)</script>",
        ]);

        $response = $this->api('/office/api/financiero/content/publications/'.$publication->id)
            ->assertOk()
            ->assertJsonPath('data.title', 'Cierre')
            ->assertJsonPath('data.date', '2026-12-15')
            ->assertJsonPath('data.importance', 'normal')
            ->assertJsonPath('data.imageUrl', 'https://ideal-10.com/storage/publications/covers/cierre.jpg')
            ->assertJsonPath('data.link', 'https://ideal-10.com/cierre');

        $html = $response->json('data.html');
        $this->assertStringContainsString('<strong>Atención</strong>', $html);
        $this->assertStringContainsString('src="https://ideal-10.com/storage/publications/paso.png"', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function test_inactive_or_missing_publications_are_not_found(): void
    {
        $expired = Publication::create(['title' => 'Vencida', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-14']);
        $future = Publication::create(['title' => 'Mañana', 'starts_on' => '2026-12-16']);

        $this->api('/office/api/financiero/content/publications/'.$expired->id)->assertNotFound();
        $this->api('/office/api/financiero/content/publications/'.$future->id)->assertNotFound();
        $this->api('/office/api/financiero/content/publications/999')->assertNotFound();
        $this->api('/office/api/financiero/content/publications/abc')->assertNotFound();
    }
}
