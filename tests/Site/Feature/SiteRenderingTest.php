<?php

namespace Tests\Site\Feature;

use App\Models\AdminUser;
use App\Site\Support\SiteSsrGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Ssr\Gateway;
use Tests\Site\Concerns\RendersWithSsr;
use Tests\TestCase;

/** The Site is server-rendered with its own bundle; the other subapps aren't. */
class SiteRenderingTest extends TestCase
{
    use RefreshDatabase, RendersWithSsr;

    public function test_site_pages_arrive_rendered_with_the_site_bundle(): void
    {
        $this->assertInstanceOf(SiteSsrGateway::class, app(Gateway::class));

        $this->get('/')
            ->assertOk()
            ->assertSee('data-server-rendered="true"', false)
            ->assertSee('IDEAL.10 organiza la gestión', false)
            ->assertSee('/build/assets/site-', false)
            ->assertDontSee('/build/assets/admin-', false);
    }

    public function test_a_page_is_drawn_in_the_browser_when_the_ssr_process_does_not_answer_in_time(): void
    {
        config(['inertia.ssr.throw_on_error' => false]);
        $limits = [];
        Http::fake(function (ClientRequest $request, array $options) use (&$limits): never {
            $limits[] = $options['timeout'];

            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $this->get('/')
            ->assertOk()
            ->assertDontSee('data-server-rendered', false)
            ->assertSee('/build/assets/site-', false);
        rescue(fn () => Http::get('http://another.test'), report: false);

        $this->assertSame([3, 30], $limits, 'Only the SSR request has the short limit.');
    }

    public function test_admin_pages_are_rendered_in_the_browser_only(): void
    {
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertDontSee('data-server-rendered', false)
            ->assertDontSee('/build/assets/site-', false);
    }

    public function test_missing_pages_on_an_admin_domain_get_the_site_404_page(): void
    {
        $this->get('/no-existe')
            ->assertNotFound()
            ->assertSee('Página no encontrada.', false)
            ->assertSee('<title data-inertia>Página no encontrada - IDEAL.10</title>', false);

        // A signed-in admin on a missing record gets the same page.
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->get('/admin/tenants/01JZZZZZZZZZZZZZZZZZZZZZZZ/edit')
            ->assertNotFound()
            ->assertSee('Página no encontrada.', false);
    }

    public function test_an_inertia_visit_to_a_missing_page_becomes_a_full_page_load(): void
    {
        $this->withHeaders(['X-Inertia' => 'true'])
            ->get('/no-existe')
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/no-existe'));
    }

    public function test_json_requests_keep_the_plain_404(): void
    {
        $this->getJson('/no-existe')
            ->assertNotFound()
            ->assertJsonMissing(['component' => 'Error']);
    }
}
