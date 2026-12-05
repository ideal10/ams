<?php

namespace Tests\Site\Feature;

use App\Site\Models\Client;
use App\Site\Models\ProductModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Site\Concerns\RendersWithSsr;
use Tests\TestCase;

class HomeIntegrationDiagramTest extends TestCase
{
    use RefreshDatabase, RendersWithSsr;

    private function makeProductModules(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            ProductModule::factory()->create([
                'name' => "Componente de prueba {$i}",
                'body' => "Resumen {$i}",
                'order' => $i,
            ]);
        }
    }

    /** @return array<string, array{int, string}> */
    public static function layouts(): array
    {
        return [
            'too few for a ring' => [2, 'list'],
            'smallest ring' => [3, 'ring'],
            'current six' => [6, 'ring'],
            'largest full ring' => [8, 'ring'],
            'smallest compact ring' => [9, 'compact'],
            'largest compact ring' => [16, 'compact'],
            'too many for a ring' => [17, 'list'],
        ];
    }

    #[DataProvider('layouts')]
    public function test_hero_layout_adapts_to_the_number_of_product_modules(int $count, string $mode): void
    {
        $this->makeProductModules($count);

        $response = $this->get(route('site.home'))->assertOk();

        if ($mode === 'list') {
            $response->assertDontSee('data-diagram-mode', false)->assertSee('Procesos integrados');
        } else {
            $response->assertSee('data-diagram-mode="'.$mode.'"', false);
        }

        // Every product module links to its page, whatever the layout.
        foreach (ProductModule::all() as $productModule) {
            $response->assertSee('href="'.$this->siteLinkHref('/componentes/'.$productModule->slug).'"', false);
        }
    }

    public function test_ring_labels_drop_the_componente_prefix(): void
    {
        $this->makeProductModules(5);

        $this->get(route('site.home'))
            ->assertSee('>Prueba 1</span>', false)
            ->assertSee('Módulos en 5 componentes');
    }

    public function test_status_chips_only_show_next_to_small_rings(): void
    {
        $this->makeProductModules(6);
        $this->get(route('site.home'))->assertSee('CDP aprobado');

        $this->makeProductModules(1);
        $this->get(route('site.home'))->assertDontSee('CDP aprobado');
    }

    public function test_entities_stat_counts_every_client_including_ticker_only_ones(): void
    {
        Client::factory()->create(['name' => 'Alcaldía A']);
        Client::factory()->create(['name' => 'Alcaldía B']);
        Client::factory()->create(['name' => 'Empresa C', 'extra' => true]);

        $this->get(route('site.home'))
            ->assertSeeInOrder(['3+', 'Entidades atendidas'])
            ->assertSeeInOrder(['Desde', '2012', 'Con entidades públicas']);
    }
}
