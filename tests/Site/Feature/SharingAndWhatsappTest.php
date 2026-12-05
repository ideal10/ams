<?php

namespace Tests\Site\Feature;

use App\Site\Models\SupportPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Site\Concerns\RendersWithSsr;
use Tests\TestCase;

class SharingAndWhatsappTest extends TestCase
{
    use RefreshDatabase, RendersWithSsr;

    public function test_pages_carry_a_link_preview_with_an_absolute_image(): void
    {
        $this->assertFileExists(public_path('assets/img/og-image.png'));

        $this->get('/nosotros')
            ->assertOk()
            ->assertSee('<title data-inertia>¿Quiénes somos? - IDEAL.10</title>', false)
            ->assertSee('<meta property="og:title" content="¿Quiénes somos? - IDEAL.10" data-inertia="og:title">', false)
            ->assertSee('<meta property="og:url" content="'.url('/nosotros').'" data-inertia="og:url">', false)
            ->assertSee('<link rel="canonical" href="'.url('/nosotros').'" data-inertia="canonical">', false)
            ->assertSee('<meta property="og:image" content="'.url('/assets/img/og-image.png').'" data-inertia="og:image">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image" data-inertia="twitter:card">', false);
    }

    public function test_floating_button_opens_the_first_active_whatsapp_number_with_a_greeting(): void
    {
        SupportPhone::factory()->dial()->create(['order' => 1]);
        SupportPhone::factory()->inactive()->create(['order' => 2]);
        $first = SupportPhone::factory()->create(['number' => '3125863064', 'order' => 3]);
        SupportPhone::factory()->create(['order' => 4]);

        $this->get('/')->assertSeeInOrder(['href="'.route('site.whatsapp.open', $first).'"', 'data-whatsapp-float'], false);

        // The counter route sends the visitor on to the chat with the greeting typed.
        $this->get(route('site.whatsapp.open', $first))->assertRedirect(
            'https://wa.me/573125863064?text='.rawurlencode('Hola, quiero más información sobre IDEAL.10.'),
        );
    }

    public function test_floating_button_is_hidden_without_an_active_whatsapp_number(): void
    {
        SupportPhone::factory()->dial()->create();

        $this->get('/')->assertOk()->assertDontSee('data-whatsapp-float', false);
    }

    public function test_home_closes_with_the_admin_phones_and_the_city(): void
    {
        $chat = SupportPhone::factory()->create(['number' => '3125863064', 'order' => 1]);
        SupportPhone::factory()->dial()->create(['number' => '6086701234', 'order' => 2]);
        SupportPhone::factory()->inactive()->create(['number' => '3001112233', 'order' => 3]);

        $this->get('/')
            ->assertSeeInOrder([
                'Atención desde Villavicencio',
                'href="'.route('site.whatsapp.open', $chat).'"',
                '312 586 3064',
                'href="tel:+576086701234"',
                '608 670 1234',
                'Villavicencio, Meta',
            ], false)
            ->assertDontSee('300 111 2233');
    }
}
