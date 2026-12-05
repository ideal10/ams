<?php

namespace Tests\Site\Feature;

use App\Site\Models\SupportPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ContactFormTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function valid(array $overrides = []): array
    {
        return [
            'nombre' => 'Ana',
            'apellido' => 'Pérez',
            'entidad' => 'Alcaldía de ejemplo',
            'telefono' => '320 000 0000',
            'email' => 'ana@example.com',
            'message' => 'Necesitamos soporte para presupuesto.',
        ] + $overrides;
    }

    public function test_the_page_lists_only_the_active_phones(): void
    {
        SupportPhone::factory()->create();
        SupportPhone::factory()->inactive()->create();

        $this->get(route('site.contact'))->assertInertia(fn (Assert $page) => $page
            ->component('Contact')
            ->has('phones', 1)
        );
    }

    public function test_a_valid_message_is_accepted(): void
    {
        $this->from(route('site.contact'))
            ->post(route('site.contact.store'), $this->valid())
            ->assertRedirect(route('site.contact'))
            ->assertSessionHas('site.success');
    }

    public function test_the_thank_you_message_is_shown_after_sending(): void
    {
        $this->withSession(['site.success' => 'Gracias por escribirnos. Te contactaremos pronto.'])
            ->get(route('site.contact'))
            ->assertInertia(fn (Assert $page) => $page->where('flash.success', 'Gracias por escribirnos. Te contactaremos pronto.'));
    }

    public function test_required_fields_and_email_are_validated(): void
    {
        $this->from(route('site.contact'))
            ->post(route('site.contact.store'), ['email' => 'no-es-correo'])
            ->assertRedirect(route('site.contact'))
            ->assertSessionHasErrors(['nombre', 'apellido', 'entidad', 'telefono', 'email'])
            ->assertSessionDoesntHaveErrors('message');
    }

    public function test_bots_filling_the_hidden_field_are_rejected(): void
    {
        $this->post(route('site.contact.store'), $this->valid(['website' => 'http://spam.example']))
            ->assertSessionHasErrors('website');
    }

    public function test_sending_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('site.contact.store'), $this->valid())->assertRedirect();
        }

        $this->post(route('site.contact.store'), $this->valid())->assertTooManyRequests();
    }
}
