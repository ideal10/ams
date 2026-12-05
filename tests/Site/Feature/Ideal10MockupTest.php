<?php

namespace Tests\Site\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Site\Concerns\RendersWithSsr;
use Tests\TestCase;

class Ideal10MockupTest extends TestCase
{
    use RefreshDatabase, RendersWithSsr;

    public function test_hero_shows_the_code_drawn_software_screen_instead_of_a_screenshot(): void
    {
        $this->get(route('site.ideal10'))
            ->assertOk()
            ->assertDontSee('menu_ideal-1400', false)
            ->assertSee('IDEAL 10 SAS - Presupuesto CCPET')
            ->assertSee('Cuenta CCPET y clasificadores complementarios')
            // Sample data only: never a real client's name.
            ->assertSee('Municipio de ejemplo');
    }
}
