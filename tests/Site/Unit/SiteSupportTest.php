<?php

namespace Tests\Site\Unit;

use App\Site\Models\ProductModule;
use App\Site\Models\SupportPhone;
use App\Site\Support\Icons;
use App\Site\Support\IntegrationDiagram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteSupportTest extends TestCase
{
    use RefreshDatabase;

    public function test_icons_draw_featured_library_and_unknown_keys(): void
    {
        $this->assertStringContainsString('d="m8 8-4 4 4 4', Icons::svg('code'));
        $this->assertStringStartsWith('<g stroke="currentColor"', Icons::svg('anchor'));
        $this->assertTrue(Icons::exists('anchor'));
        $this->assertSame(Icons::svg(Icons::DEFAULT), Icons::svg('no-such-icon'));
        $this->assertSame(Icons::svg(Icons::DEFAULT), Icons::svg(null));
    }

    public function test_integration_diagram_layout_limits(): void
    {
        $this->assertSame(['mode' => 'list', 'iconsOnPhones' => false, 'chips' => false], IntegrationDiagram::layout(2));
        $this->assertSame(['mode' => 'ring', 'iconsOnPhones' => false, 'chips' => true], IntegrationDiagram::layout(6));
        $this->assertSame(['mode' => 'ring', 'iconsOnPhones' => true, 'chips' => false], IntegrationDiagram::layout(7));
        $this->assertSame(['mode' => 'compact', 'iconsOnPhones' => false, 'chips' => false], IntegrationDiagram::layout(16));
        $this->assertSame(['mode' => 'list', 'iconsOnPhones' => false, 'chips' => false], IntegrationDiagram::layout(17));
    }

    public function test_product_module_public_data(): void
    {
        $productModule = ProductModule::factory()->create(['name' => 'Componente de bienes y logística', 'icon' => 'wallet', 'wide' => true]);

        $this->assertSame([
            'slug' => 'componente-de-bienes-y-logistica',
            'name' => 'Componente de bienes y logística',
            'shortName' => 'Bienes y logística',
            'body' => $productModule->body,
            'wide' => true,
            'iconSvg' => Icons::svg('wallet'),
        ], $productModule->publicData());
    }

    public function test_support_phone_public_data_links_whatsapp_through_the_counter(): void
    {
        $whatsapp = SupportPhone::factory()->create(['number' => '+57 312-586-3064']);
        $landline = SupportPhone::factory()->dial()->create(['number' => '6086701234']);

        $this->assertSame([
            'id' => $whatsapp->id,
            'href' => route('site.whatsapp.open', $whatsapp),
            'number' => '312 586 3064',
            'label' => 'WhatsApp',
            'isWhatsapp' => true,
        ], $whatsapp->publicData());

        $this->assertSame('tel:+576086701234', $landline->publicData()['href']);
        $this->assertSame('Teléfono', $landline->publicData()['label']);
    }
}
