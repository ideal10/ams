<?php

namespace Tests\Admin\Feature;

use App\Site\Models\SupportPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Admin\Concerns\BootsWithTheSiteDark;
use Tests\TestCase;

/**
 * The site merge lands dark: with neither `APP_ADMIN_DOMAINS` nor
 * `APP_SITE_DOMAINS` configured, every central domain serves Admin as on
 * main, the admin domains keep main's welcome page at `/`, the marketing Site
 * is not served, and nothing new is sent to Financiero or anywhere else.
 * (Counter's Tailwind restyle is behind `counter-restyle`, see
 * `Tests\Counter\Feature\CounterRestyleFlagTest`.)
 */
class SiteMergeFlagsOffTest extends TestCase
{
    use BootsWithTheSiteDark;
    use RefreshDatabase;

    public function test_admin_is_served_on_every_central_domain(): void
    {
        $this->assertNull(config('tenancy.admin_domains'));
        $this->assertSame(config('tenancy.central_domains'), $this->domainsOfRoutesNamed('admin.'));
    }

    public function test_no_site_route_is_registered(): void
    {
        $this->assertSame([], $this->domainsOfRoutesNamed('site.'));
    }

    public function test_no_central_apex_is_redirected(): void
    {
        $this->assertSame([], $this->domainsOfRoutesNamed('central-apex-redirect.'));
    }

    public function test_the_home_page_is_mains_welcome_page(): void
    {
        $this->get('http://localhost/')
            ->assertOk()
            ->assertViewIs('welcome')
            ->assertInertia(fn ($page) => $page->component('Welcome'));
    }

    public function test_site_pages_answer_the_framework_404(): void
    {
        foreach (['/nosotros', '/entidades', '/politica-de-tratamiento-de-datos', '/ideal-10'] as $path) {
            $this->get('http://localhost'.$path)
                ->assertNotFound()
                ->assertDontSee('Página no encontrada.');
        }
    }

    public function test_the_admin_sign_in_page_is_served(): void
    {
        $this->get('http://localhost/admin/login')->assertOk();
    }

    public function test_whatsapp_links_open_the_chat_directly_without_the_site_counter(): void
    {
        $phone = SupportPhone::factory()->create(['number' => '3001234567']);

        $this->assertSame('https://wa.me/573001234567', $phone->publicHref());
    }

    public function test_nothing_is_sent_to_financiero_or_any_other_host(): void
    {
        Http::fake();
        Http::preventStrayRequests();

        $this->get('http://localhost/')->assertOk();
        $this->get('http://localhost/admin/login')->assertOk();

        Http::assertNothingSent();
    }

    /**
     * @return list<string|null>
     */
    private function domainsOfRoutesNamed(string $prefix): array
    {
        return collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), $prefix))
            ->map(fn ($route) => $route->getDomain())
            ->unique()
            ->values()
            ->all();
    }
}
