<?php

namespace Tests\Site\Feature;

use App\Models\AdminUser;
use App\Site\Models\PrivacyPolicyVersion;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Site\Concerns\RendersWithSsr;
use Tests\TestCase;

/** /politica-de-tratamiento-de-datos: the data policy in force, with an index of its sections. */
class PrivacyPolicyPageTest extends TestCase
{
    use RefreshDatabase, RendersWithSsr;

    private function publish(string $content): PrivacyPolicyVersion
    {
        $draft = PrivacyPolicyVersion::draft() ?? new PrivacyPolicyVersion;
        $draft->fill(['content' => $content])->save();

        return PrivacyPolicyVersion::publish($draft, AdminUser::factory()->create());
    }

    public function test_without_a_policy_in_force_the_page_is_not_found_and_the_footer_has_no_link(): void
    {
        $this->get(route('site.privacy-policy'))->assertNotFound();
        $this->get(route('site.home'))->assertInertia(fn (Assert $page) => $page->where('hasPrivacyPolicy', false));

        $this->publish('Uno {{fecha_vigencia}}')->withdraw(AdminUser::factory()->create(), 'Error', 'admin@example.com');

        $this->get(route('site.privacy-policy'))->assertNotFound();
        $this->get(route('site.home'))->assertInertia(fn (Assert $page) => $page->where('hasPrivacyPolicy', false));
    }

    public function test_the_page_shows_the_version_in_force_with_an_index_of_its_sections(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 15:00', 'America/Bogota'));
        $this->publish('Versión vieja {{fecha_vigencia}}');
        $this->publish("Vigente desde el {{fecha_vigencia}}.\n\n## 1. Responsable\n\nTexto.\n\n## 2. Derechos del titular\n\nMás texto.\n\n## 2. Derechos del titular\n\nRepetido.");

        $this->get(route('site.privacy-policy'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('PrivacyPolicy')
            ->where('publishedAt', '15 de diciembre de 2026')
            ->where('toc', [
                ['id' => '1-responsable', 'title' => '1. Responsable'],
                ['id' => '2-derechos-del-titular', 'title' => '2. Derechos del titular'],
                ['id' => '2-derechos-del-titular-2', 'title' => '2. Derechos del titular'],
            ])
            ->where('html', fn (string $html) => str_contains($html, '<h2 id="2-derechos-del-titular-2">')
                && str_contains($html, 'Vigente desde el 15 de diciembre de 2026.')
                && ! str_contains($html, 'Versión vieja'))
            ->missing('number')
            ->where('hasPrivacyPolicy', true)
        );
    }

    public function test_raw_html_in_the_policy_is_not_rendered(): void
    {
        $this->publish("{{fecha_vigencia}}\n\n<img src=x onerror=alert(1)>\n\n[click](javascript:alert(1))");

        $this->get(route('site.privacy-policy'))
            ->assertOk()
            ->assertDontSee('onerror=alert(1)', false)
            ->assertDontSee('javascript:alert(1)', false);
    }

    public function test_the_page_arrives_rendered_with_its_index_and_the_footer_links_to_it(): void
    {
        $this->publish("Vigente desde el {{fecha_vigencia}}.\n\n## 1. Responsable\n\nIDEAL 10 S.A.S.");

        $this->get(route('site.privacy-policy'))
            ->assertOk()
            ->assertSee('data-server-rendered="true"', false)
            ->assertSee('Política de tratamiento de datos personales')
            ->assertSee('<h2 id="1-responsable">1. Responsable</h2>', false)
            ->assertSee('href="#1-responsable"', false)
            ->assertSee('Imprimir o guardar en PDF');

        $this->get(route('site.home'))
            ->assertOk()
            ->assertSee('href="'.$this->siteLinkHref('/politica-de-tratamiento-de-datos').'"', false);
    }
}
