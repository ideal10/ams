<?php

namespace Tests\Site\Feature;

use App\Site\Models\InterestLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InterestLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_links_are_split_into_portals_and_downloads(): void
    {
        InterestLink::factory()->create(['title' => 'CGN', 'url' => 'https://www.contaduria.gov.co/consultas', 'order' => 1]);
        $file = InterestLink::factory()->file()->create(['title' => 'Matriz', 'order' => 2]);
        InterestLink::factory()->inactive()->create(['title' => 'Oculto']);

        $this->get('/enlaces_de_interes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('InterestLinks')
                ->has('portals', 1)
                ->where('portals.0.domain', 'www.contaduria.gov.co')
                ->has('files', 1)
                ->where('files.0.url', route('site.interest-links.download', $file))
            );
    }

    public function test_a_file_downloads_with_its_original_name(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('interest-links/abc.xlsx', 'contenido');
        $link = InterestLink::factory()->file('interest-links/abc.xlsx', 'Matriz junio.xlsx')->create();

        $this->get(route('site.interest-links.download', $link))
            ->assertOk()
            ->assertDownload('Matriz junio.xlsx');
    }

    public function test_external_inactive_or_missing_files_do_not_download(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('interest-links/abc.xlsx', 'contenido');

        $external = InterestLink::factory()->create();
        $inactive = InterestLink::factory()->file('interest-links/abc.xlsx')->inactive()->create();
        $missing = InterestLink::factory()->file('interest-links/no-existe.xlsx')->create();

        foreach ([$external, $inactive, $missing] as $link) {
            $this->get(route('site.interest-links.download', $link))->assertNotFound();
        }
    }
}
