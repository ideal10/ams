<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Site\Models\HelpArticle;
use App\Site\Models\HelpModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class HelpArticleControllerTest extends TestCase
{
    use RefreshDatabase;

    private HelpModule $module;

    protected function setUp(): void
    {
        parent::setUp();

        $this->module = HelpModule::create(['name' => 'Contabilidad', 'financiero_module_id' => 1]);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'help_module_id' => $this->module->id,
            'title' => '¿Cómo crear un comprobante?',
            'content' => "### Pasos\n\n1. Abre **Comprobantes**.",
            'published' => false,
            ...$overrides,
        ];
    }

    public function test_a_modules_page_lists_its_articles_in_order(): void
    {
        $otherModule = HelpModule::create(['name' => 'Tesorería']);
        $otherModule->articles()->create(['title' => 'Recaudos']);
        $second = $this->module->articles()->create(['title' => 'Segundo', 'published' => true, 'order' => 2]);
        $first = $this->module->articles()->create(['title' => 'Primero', 'order' => 1]);

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')->get(route('admin.help-modules.show', $this->module))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('help-articles/Index')
                ->where('module.name', 'Contabilidad')
                ->where('module.financieroModule', 'Contabilidad')
                ->has('articles', 2)
                ->where('articles.0.slug', $first->slug)
                ->where('articles.0.published', false)
                ->where('articles.1.slug', $second->slug)
                ->where('articles.1.published', true)
            );
    }

    public function test_a_new_article_starts_in_the_module_it_was_added_from(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->get(route('admin.help-articles.create', ['module' => $this->module->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('help-articles/Form')
                ->where('article', null)
                ->where('module.id', $this->module->id)
                ->where('modules.0.name', 'Contabilidad')
            );
    }

    public function test_a_new_article_needs_a_module(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->get(route('admin.help-articles.create'))
            ->assertNotFound();
    }

    public function test_admin_creates_a_draft_with_a_slug_from_the_title(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->post(route('admin.help-articles.store'), $this->payload())
            ->assertRedirect(route('admin.help-modules.show', $this->module));

        $article = HelpArticle::sole();
        $this->assertSame('como-crear-un-comprobante', $article->slug);
        $this->assertFalse($article->published);
        $this->assertSame($this->module->id, $article->help_module_id);
    }

    public function test_the_module_and_title_are_required(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->post(route('admin.help-articles.store'), $this->payload(['help_module_id' => '', 'title' => '']))
            ->assertSessionHasErrors(['help_module_id' => 'Elige el módulo del artículo.', 'title']);

        $this->assertDatabaseCount('help_articles', 0);
    }

    public function test_renaming_keeps_the_address_and_the_slug_cannot_be_forced(): void
    {
        $article = HelpArticle::create($this->payload());

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->put(route('admin.help-articles.update', $article), $this->payload(['title' => 'Comprobantes contables', 'slug' => 'otro']))
            ->assertSessionHasNoErrors();

        $article->refresh();
        $this->assertSame('Comprobantes contables', $article->title);
        $this->assertSame('como-crear-un-comprobante', $article->slug);
    }

    public function test_moving_an_article_to_another_module_puts_it_last(): void
    {
        $tesoreria = HelpModule::create(['name' => 'Tesorería']);
        $tesoreria->articles()->create(['title' => 'Recaudos']);
        $article = HelpArticle::create($this->payload());

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->put(route('admin.help-articles.update', $article), $this->payload(['help_module_id' => $tesoreria->id]));

        $this->assertSame(['Recaudos', '¿Cómo crear un comprobante?'], $tesoreria->articles()->ordered()->pluck('title')->all());
    }

    public function test_toggle_publishes_and_unpublishes_and_is_audited(): void
    {
        $article = HelpArticle::create($this->payload());
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');

        $this->patch(route('admin.help-articles.toggle', $article));
        $this->assertTrue($article->fresh()->published);

        $this->patch(route('admin.help-articles.toggle', $article));
        $this->assertFalse($article->fresh()->published);

        $updates = Activity::where('subject_type', 'help_article')->where('event', 'updated')->orderBy('id')->get();
        $this->assertSame([[false, true], [true, false]], $updates->map(fn (Activity $log): array => [$log->attribute_changes['old']['published'], $log->attribute_changes['attributes']['published']])->all());
    }

    public function test_the_whole_content_is_kept_in_the_audit_log(): void
    {
        $long = str_repeat('Paso a paso del cierre contable. ', 40);
        $article = HelpArticle::create($this->payload(['content' => $long]));
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');

        $this->put(route('admin.help-articles.update', $article), $this->payload(['content' => $long.'Fin.']));

        $log = Activity::where('subject_type', 'help_article')->where('event', 'updated')->sole();
        $this->assertSame($long.'Fin.', $log->attribute_changes['attributes']['content']);
    }

    public function test_audit_log_shows_the_module_name_and_section(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->post(route('admin.help-articles.store'), $this->payload());

        $this->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('days.0.logs.0.module', 'Artículos de ayuda')
                ->where('modules', fn ($modules) => collect($modules)->contains('Artículos de ayuda'))
            );
    }

    public function test_articles_are_reordered_within_their_module(): void
    {
        $first = HelpArticle::create($this->payload(['title' => 'Uno']));
        $second = HelpArticle::create($this->payload(['title' => 'Dos']));

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->post(route('admin.help-articles.reorder'), ['ids' => [$second->id, $first->id]]);

        $this->assertSame(['Dos', 'Uno'], $this->module->articles()->ordered()->pluck('title')->all());
    }

    public function test_insert_image_stores_it_in_the_help_folder(): void
    {
        Storage::fake('public');

        $response = $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->post(route('admin.help-articles.images.store'), ['image' => UploadedFile::fake()->image('paso_1.png')])
            ->assertOk();

        $this->assertStringStartsWith('/storage/help-articles/', $response->json('url'));
        $this->assertSame('![paso 1]('.$response->json('url').')', $response->json('markdown'));
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $response->json('url')));
    }

    public function test_deleting_an_article_deletes_its_images(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('help-articles/paso.png', 'png');
        $article = HelpArticle::create($this->payload(['content' => '![paso](/storage/help-articles/paso.png)']));

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')->delete(route('admin.help-articles.destroy', $article));

        $this->assertModelMissing($article);
        Storage::disk('public')->assertMissing('help-articles/paso.png');
    }

    public function test_permissions_follow_the_roles_matrix(): void
    {
        $article = HelpArticle::create($this->payload());
        $this->actingAs(AdminUser::factory()->withPermissions('help.view')->create(), 'admin');

        $this->get(route('admin.help-modules.show', $this->module))->assertOk();
        $this->get(route('admin.help-articles.create', ['module' => $this->module->id]))->assertForbidden();
        $this->post(route('admin.help-articles.store'), $this->payload())->assertForbidden();
        $this->put(route('admin.help-articles.update', $article), $this->payload())->assertForbidden();
        $this->patch(route('admin.help-articles.toggle', $article))->assertForbidden();
        $this->delete(route('admin.help-articles.destroy', $article))->assertForbidden();
        $this->post(route('admin.help-articles.images.store'), ['image' => UploadedFile::fake()->image('x.png')])->assertForbidden();
    }
}
