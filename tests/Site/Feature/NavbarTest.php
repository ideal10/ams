<?php

namespace Tests\Site\Feature;

use App\Site\Models\ProductModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Site\Concerns\RendersWithSsr;
use Tests\TestCase;

/** The Site menu's links are fixed in code. */
class NavbarTest extends TestCase
{
    use RefreshDatabase, RendersWithSsr;

    public function test_menu_shows_the_site_pages_in_order(): void
    {
        $this->get('/')->assertOk()->assertSeeInOrder([
            'class="nav-link-active" aria-current="page" href="'.$this->siteLinkHref('/').'">Inicio</a>',
            'class="nav-link" href="'.$this->siteLinkHref('/nosotros').'">¿Quiénes somos?</a>',
            'class="nav-link" href="'.$this->siteLinkHref('/ideal-10').'">Ideal.10</a>',
            'class="nav-link" href="'.$this->siteLinkHref('/enlaces_de_interes').'">Enlaces de interés</a>',
            'class="nav-link" href="'.$this->siteLinkHref('/contacto').'">Contáctanos</a>',
        ], false);
    }

    public function test_current_section_is_highlighted(): void
    {
        $this->get('/nosotros')->assertSee('class="nav-link-active" aria-current="page" href="'.$this->siteLinkHref('/nosotros').'"', false);

        // A product module page belongs to the Ideal.10 section.
        $productModule = ProductModule::factory()->create(['name' => 'Componente financiero']);
        $this->get(route('site.product-modules.show', $productModule))
            ->assertSee('class="nav-link-active" aria-current="page" href="'.$this->siteLinkHref('/ideal-10').'"', false)
            ->assertSee('class="nav-link" href="'.$this->siteLinkHref('/').'">Inicio</a>', false);
    }

    public function test_sign_in_cta_leads_to_the_admin_login_and_moves_into_the_menu_on_phones(): void
    {
        $login = $this->siteHref('/admin/login');

        $this->get('/')->assertSeeInOrder([
            // Header button, hidden below the sm breakpoint...
            'href="'.$login.'" rel="nofollow" class="btn-compact-primary hidden sm:inline-flex">Acceso al sistema</a>',
            // ...and its phone-only twin at the end of the collapsible menu.
            'href="'.$this->siteLinkHref('/contacto').'"',
            '<li class="mt-2 sm:hidden">',
            'href="'.$login.'" rel="nofollow" class="btn-primary w-full justify-center">Acceso al sistema</a>',
        ], false);
    }
}
