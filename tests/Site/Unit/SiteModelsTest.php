<?php

namespace Tests\Site\Unit;

use App\Enums\EntityLinkKind;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Site\Models\Client;
use App\Site\Models\EntityLink;
use App\Site\Models\InterestLink;
use App\Site\Models\ProductModule;
use App\Site\Models\Service;
use App\Site\Models\SiteVisit;
use App\Site\Models\SupportPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class SiteModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_central_schema_has_the_site_tables_and_admin_locale(): void
    {
        foreach (['services', 'clients', 'entity_links', 'product_modules', 'interest_links', 'support_phones', 'site_visits'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }

        foreach (['client_id', 'subdomain', 'is_listed'] as $column) {
            $this->assertTrue(Schema::hasColumn('entities', $column), $column);
        }

        $this->assertTrue(Schema::hasColumn('admin_users', 'locale'));
        $this->assertSame('es', AdminUser::factory()->create()->fresh()->locale);
    }

    public function test_factories_create_every_model(): void
    {
        foreach ([Service::class, Client::class, EntityLink::class, ProductModule::class, InterestLink::class, SupportPhone::class, SiteVisit::class] as $model) {
            $this->assertTrue($model::factory()->create()->exists, $model);
        }
    }

    public function test_new_ordered_records_go_to_the_end_of_the_list(): void
    {
        $first = Service::factory()->create();
        $second = Service::factory()->create();

        $this->assertSame([1, 2], [$first->order, $second->order]);
        $this->assertSame([$first->id, $second->id], Service::ordered()->pluck('id')->all());
    }

    public function test_entity_product_links_are_ordered_and_typed(): void
    {
        $entity = Entity::factory()->create();
        EntityLink::factory()->for($entity)->create(['name' => 'Segundo', 'order' => 2]);
        EntityLink::factory()->for($entity)->create(['name' => 'Primero', 'order' => 1, 'kind' => EntityLinkKind::Other, 'href' => 'https://sede.example.gov.co/x']);

        $this->assertSame(['Primero', 'Segundo'], $entity->links->pluck('name')->all());
        $this->assertSame(EntityLinkKind::Other, $entity->links->first()->kind);
        $this->assertSame('sede.example.gov.co', $entity->links->first()->host());
        $this->assertSame(['website', 'other'], array_column(EntityLinkKind::cases(), 'value'), 'Financiero is built from the subdomain, never stored');
        $this->assertSame("Primero ({$entity->name})", $entity->links->first()->auditLabel());
    }

    public function test_entity_logo_prefers_its_own_branding_logo(): void
    {
        $client = Client::factory()->create(['img' => 'clients/a.svg']);

        $this->assertStringEndsWith('entities/own.svg', Entity::factory()->create(['branding' => ['logo' => 'entities/own.svg'], 'client_id' => $client->id])->logo_url);
        $this->assertSame('https://cdn.test/logo.png', Entity::factory()->create(['branding' => ['logo' => 'https://cdn.test/logo.png']])->logo_url);
        $this->assertNull(Entity::factory()->create()->logo_url);
    }

    public function test_product_module_short_name_and_markdown(): void
    {
        $module = ProductModule::factory()->make(['name' => 'Componente de bienes y logística']);

        $this->assertSame('Bienes y logística', $module->short_name);
        $this->assertStringNotContainsString('<script>', ProductModule::renderMarkdown('<script>x</script>**ok**'));
    }

    public function test_logo_falls_back_to_the_client_logo_then_to_initials(): void
    {
        $client = Client::factory()->create(['img' => 'clients/a.svg']);
        $entity = Entity::factory()->create(['name' => 'Alcaldía de Ibagué', 'client_id' => $client->id]);

        $this->assertStringEndsWith('clients/a.svg', $entity->logo_url);
        $this->assertSame('AI', $entity->initials);
    }

    public function test_deleting_a_client_keeps_entities_but_drops_the_logo_link(): void
    {
        $client = Client::factory()->create();
        $entity = Entity::factory()->create(['client_id' => $client->id]);

        $this->assertSame([$entity->name], $client->logoUsers());

        $client->delete();

        $this->assertNull($entity->fresh()->client_id);
    }

    public function test_deleting_an_entity_deletes_its_product_links(): void
    {
        $link = EntityLink::factory()->create();

        $link->entity->delete();

        $this->assertModelMissing($link);
    }

    public function test_support_phone_normalises_numbers_and_builds_links(): void
    {
        $this->assertSame('3125863064', SupportPhone::normalizeNumber('+57 312-586-3064'));
        $phone = SupportPhone::factory()->make(['number' => '3125863064', 'type' => 'whatsapp']);

        $this->assertSame('312 586 3064', $phone->formattedNumber());
        $this->assertSame('https://wa.me/573125863064', $phone->href());
        $this->assertSame('tel:+576012345678', SupportPhone::factory()->make(['number' => '6012345678', 'type' => 'dial'])->href());
    }

    public function test_content_changes_are_audited_in_the_central_activity_log(): void
    {
        $service = Service::factory()->create();
        $service->update(['name' => 'Nuevo nombre']);

        $this->assertSame(
            ['created', 'updated'],
            Activity::where('subject_type', $service->getMorphClass())->orderBy('id')->pluck('event')->all(),
        );
        $this->assertSame('site_content', Activity::latest('id')->first()->log_name);
    }

    public function test_old_site_visits_are_prunable(): void
    {
        SiteVisit::factory()->create(['visited_on' => now()->subMonths(SiteVisit::KEEP_MONTHS + 1)]);
        SiteVisit::factory()->create();

        $this->assertSame(1, (new SiteVisit)->prunable()->count());
    }
}
