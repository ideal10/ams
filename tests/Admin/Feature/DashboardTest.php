<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Models\Entity;
use App\Site\Models\Client;
use App\Site\Models\EntityLink;
use App\Site\Models\InterestLink;
use App\Site\Models\PrivacyPolicyVersion;
use App\Site\Models\ProductModule;
use App\Site\Models\Service;
use App\Site\Models\SiteVisit;
use App\Site\Models\SupportPhone;
use App\Site\Support\SiteHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The panel's home: section counts, recent changes, the public site's
 * health, visits and the entity search, each limited to what the user may open.
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{ok: bool, title: string, detail: string, route: string}> keyed by route */
    private function checks(): array
    {
        return collect(SiteHealth::checks())->keyBy('route')->all();
    }

    public function test_site_health_is_all_green_when_the_content_fits_the_public_site(): void
    {
        Storage::fake('public');
        SupportPhone::factory()->create(['number' => '3125863064', 'type' => 'whatsapp']);
        ProductModule::factory()->count(6)->create();
        Service::factory()->count(6)->create();
        Client::create(['name' => 'Alcaldía', 'img' => UploadedFile::fake()->image('a.png')->store('clients', 'public')]);
        PrivacyPolicyVersion::publish(PrivacyPolicyVersion::create(['content' => 'Política']), AdminUser::factory()->create());

        foreach ($this->checks() as $route => $check) {
            $this->assertTrue($check['ok'], "{$route}: {$check['title']}");
        }
        $this->assertSame('Los botones de chat abren el 312 586 3064.', $this->checks()['admin.support-phones.index']['detail']);
    }

    public function test_site_health_warns_about_what_breaks_the_public_site(): void
    {
        Storage::fake('public');
        SupportPhone::factory()->create(['number' => '6086701234', 'type' => 'dial']);
        ProductModule::factory()->count(9)->create();
        Service::factory()->count(5)->create();
        Client::create(['name' => 'Sin archivo', 'img' => 'clients/missing.png']);
        InterestLink::factory()->create(['active' => false]);

        $checks = $this->checks();

        $this->assertSame('Sin WhatsApp activo', $checks['admin.support-phones.index']['title']);
        $this->assertStringContainsString('solo íconos', $checks['admin.product-modules.index']['detail']);
        $this->assertStringContainsString('hueco', $checks['admin.services.index']['detail']);
        $this->assertSame('1 cliente sin logo', $checks['admin.clients.index']['title']);
        $this->assertSame('1 enlace inactivo', $checks['admin.interest-links.index']['title']);
        $this->assertTrue(collect($checks)->every(fn (array $check): bool => ! $check['ok']));
    }

    public function test_too_few_product_modules_fall_back_to_the_list(): void
    {
        ProductModule::factory()->count(2)->create();

        $this->assertStringContainsString('una lista', $this->checks()['admin.product-modules.index']['detail']);
    }

    public function test_dashboard_shows_counts_recent_changes_and_health(): void
    {
        // The user must not be newer than the service, or it comes first.
        $this->freezeSecond();
        $service = Service::factory()->create(['name' => 'Contabilidad']);

        $this->actingAs(AdminUser::factory()->superAdmin()->create(['name' => 'Ana']), 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('groups', fn ($groups) => collect($groups)->flatMap(fn ($group) => $group['items'])->firstWhere('label', 'Servicios')['count'] === 1)
                ->where('recent.0.title', 'Contabilidad')
                ->where('recent.0.href', route('admin.services.edit', $service))
                ->where('health', fn ($health) => collect($health)->contains('title', 'Sin WhatsApp activo'))
                ->where('visits.has', false)
                ->has('search')
            );
    }

    public function test_dashboard_only_shows_the_sections_the_user_may_open(): void
    {
        $service = Service::factory()->create();
        Client::factory()->create();

        $this->actingAs(AdminUser::factory()->withPermissions('services.view')->create(), 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('groups', fn ($groups) => collect($groups)->flatMap(fn ($group) => $group['items'])->pluck('label')->all() === ['Servicios'])
                ->where('totalItems', 1)
                // Without "update" the entry opens the list.
                ->where('recent', [[
                    'href' => route('admin.services.index'),
                    'icon' => collect($page->toArray()['props']['groups'])->flatMap(fn ($group) => $group['items'])->first()['icon'],
                    'title' => $service->name,
                    'label' => 'Servicios',
                    'date' => $service->updated_at->format('d/m/Y H:i'),
                ]])
                ->where('health', fn ($health) => collect($health)->pluck('href')->all() === [route('admin.services.index')])
                ->where('search', null)
            );
    }

    public function test_visits_card_has_figures_once_there_are_visits(): void
    {
        SiteVisit::factory()->count(3)->create(['created_at' => now()->subDay()]);

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('visits.has', true)
                ->where('visits.tiles.0.value', '3')
                ->has('visits.bars', 30)
            );
    }

    public function test_search_lists_every_sub_entity_link(): void
    {
        $entity = Entity::factory()->create(['slug' => 'el-castillo', 'name' => 'Alcaldía de El Castillo']);
        EntityLink::factory()->for($entity)->create(['name' => 'Concejo', 'href' => 'https://castilloc.ideal-10.com', 'order' => 1]);
        EntityLink::factory()->for($entity)->create(['name' => 'Personería', 'href' => 'https://castillop.ideal-10.com', 'order' => 2]);

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('search.rows.0.text', 'concejo alcaldia de el castillo castilloc.ideal-10.com')
                ->where('search.rows.0.href', 'https://castilloc.ideal-10.com')
                ->where('search.rows.1.text', 'personeria alcaldia de el castillo castillop.ideal-10.com')
                ->where('search.entities.0.name', 'Alcaldía de El Castillo')
            );
    }

    public function test_entities_without_links_lead_to_their_edit_page_for_editors_only(): void
    {
        $entity = Entity::factory()->create(['slug' => 'santa-rosalia', 'name' => 'Alcaldía de Santa Rosalía']);

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('search.rows.0.text', 'alcaldia de santa rosalia santa-rosalia')
                ->where('search.rows.0.href', route('admin.entities.edit', $entity))
                ->where('search.rows.0.entity', null)
            );

        $this->actingAs(AdminUser::factory()->withPermissions('entities.view')->create(), 'admin')
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('search.rows', [])->where('search.entities.0.name', 'Alcaldía de Santa Rosalía'));
    }

    public function test_dashboard_texts_are_translated_for_english_users(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(['locale' => 'en']), 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('health', fn ($health) => collect($health)->contains('title', 'No active WhatsApp'))
            );
    }
}
