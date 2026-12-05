<?php

namespace Tests\Site\Feature;

use App\Admin\Models\AdminUser;
use App\Site\Models\SiteVisit;
use App\Site\Models\SupportPhone;
use App\Site\Support\VisitTracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VisitTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1';

    /** @param  array<string, string>  $headers */
    private function visit(string $uri, array $headers = []): void
    {
        $this->withHeaders(['User-Agent' => self::BROWSER] + $headers)->get($uri)->assertOk();
    }

    public function test_a_site_page_view_is_counted_without_personal_data(): void
    {
        $this->visit('/nosotros', ['Referer' => 'https://www.google.com/search?q=ideal10']);

        $visit = SiteVisit::sole();
        $this->assertSame('view', $visit->kind);
        $this->assertSame('/nosotros', $visit->path);
        $this->assertSame('google.com', $visit->referrer_host);
        $this->assertSame('mobile', $visit->device);
        $this->assertSame(today()->toDateString(), $visit->visited_on->toDateString());
        // A daily hash, never the IP or the user agent.
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $visit->visitor);
        $this->assertStringNotContainsString('127.0.0.1', json_encode($visit->toArray()));
    }

    public function test_the_same_visitor_keeps_one_hash_per_day(): void
    {
        $this->visit('/');
        $this->visit('/contacto');

        $this->assertSame(1, SiteVisit::distinct()->count('visitor'));
    }

    public function test_bots_previews_prefetches_staff_and_the_admin_are_not_counted(): void
    {
        $this->withHeaders(['User-Agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)'])->get('/');
        $this->withHeaders(['User-Agent' => 'WhatsApp/2.23.20.0 A'])->get('/');
        $this->withHeaders(['User-Agent' => self::BROWSER, 'Sec-Purpose' => 'prefetch'])->get('/');
        $this->withHeaders(['User-Agent' => ''])->get('/');
        $this->withHeaders(['User-Agent' => self::BROWSER])->get(route('admin.login'));
        $this->withHeaders(['User-Agent' => self::BROWSER])->get('/no-existe');
        $this->actingAs(AdminUser::factory()->create(), 'admin')->withHeaders(['User-Agent' => self::BROWSER])->get('/');

        $this->assertSame(0, SiteVisit::count());
    }

    public function test_inertia_page_visits_count_but_partial_reloads_and_prefetches_do_not(): void
    {
        $version = $this->get('/')->viewData('page')['version'];
        SiteVisit::query()->delete();

        $inertia = ['User-Agent' => self::BROWSER, 'X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'Referer' => url('/')];

        $this->withHeaders($inertia)->get('/nosotros')->assertOk()->assertHeader('X-Inertia', 'true');
        $this->withHeaders($inertia + ['X-Inertia-Partial-Component' => 'About', 'X-Inertia-Partial-Data' => 'tickerClients'])->get('/nosotros')->assertOk();
        $this->withHeaders($inertia + ['Purpose' => 'prefetch'])->get('/contacto')->assertOk();

        $visit = SiteVisit::sole();
        $this->assertSame('/nosotros', $visit->path);
        $this->assertNull($visit->referrer_host);
    }

    public function test_own_pages_are_not_a_referrer(): void
    {
        $this->visit('/contacto', ['Referer' => url('/')]);

        $this->assertNull(SiteVisit::sole()->referrer_host);
    }

    public function test_whatsapp_clicks_are_counted_with_the_page_they_came_from(): void
    {
        $phone = SupportPhone::factory()->create(['number' => '3125863064']);

        $this->withHeaders(['User-Agent' => self::BROWSER, 'Referer' => url('/ideal-10')])
            ->get(route('site.whatsapp.open', $phone))
            ->assertRedirect($phone->whatsappHref());

        $click = SiteVisit::sole();
        $this->assertSame('whatsapp', $click->kind);
        $this->assertSame('/ideal-10', $click->path);
    }

    public function test_inactive_or_landline_numbers_do_not_open_through_the_counter(): void
    {
        $inactive = SupportPhone::factory()->inactive()->create();
        $landline = SupportPhone::factory()->dial()->create();

        $this->get(route('site.whatsapp.open', $inactive))->assertNotFound();
        $this->get(route('site.whatsapp.open', $landline))->assertNotFound();
    }

    public function test_device_detection(): void
    {
        $this->assertSame('mobile', VisitTracker::device(self::BROWSER));
        $this->assertSame('tablet', VisitTracker::device('Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X)'));
        $this->assertSame('tablet', VisitTracker::device('Mozilla/5.0 (Linux; Android 13; SM-X200) Safari/537.36'));
        $this->assertSame('desktop', VisitTracker::device('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0'));
    }

    public function test_old_visits_are_pruned(): void
    {
        SiteVisit::factory()->create(['visited_on' => today()->subMonths(14)]);
        SiteVisit::factory()->create(['visited_on' => today()]);

        $this->artisan('model:prune', ['--model' => [SiteVisit::class]])->assertSuccessful();

        $this->assertSame(1, SiteVisit::count());
    }
}
