<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Site\Models\ProductModule;
use App\Site\Support\Icons;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Contenido → Componentes: the product modules shown on the Site, each with
 * an icon from the gallery, a slug fixed at creation and a Markdown page
 * whose images are uploaded from the editor.
 */
class ProductModuleControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Componente financiero',
            'body' => 'Presupuesto y contabilidad.',
            'icon' => 'settings',
            'content' => 'Contenido.',
        ];
    }

    /**
     * @return array<string, array{string, string, list<string>}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'index' => ['GET', 'admin.product-modules.index', ['product-modules.view']],
            'create' => ['GET', 'admin.product-modules.create', ['product-modules.create']],
            'store' => ['POST', 'admin.product-modules.store', ['product-modules.create']],
            'edit' => ['GET', 'admin.product-modules.edit', ['product-modules.update']],
            'update' => ['PUT', 'admin.product-modules.update', ['product-modules.update']],
            'reorder' => ['POST', 'admin.product-modules.reorder', ['product-modules.update']],
            'destroy' => ['DELETE', 'admin.product-modules.destroy', ['product-modules.delete']],
            'image upload (create)' => ['POST', 'admin.product-modules.images.store', ['product-modules.create']],
            'image upload (update)' => ['POST', 'admin.product-modules.images.store', ['product-modules.update']],
        ];
    }

    /**
     * @param  list<string>  $permissions
     */
    #[DataProvider('protectedRoutes')]
    public function test_each_route_needs_its_permission(string $method, string $route, array $permissions): void
    {
        $url = route($route, app('router')->getRoutes()->getByName($route)->parameterNames() ? [ProductModule::factory()->create()] : []);

        $this->actingAs(AdminUser::factory()->withPermissions('services.view', 'services.create', 'services.update', 'services.delete', 'product-modules.view')->create(), 'admin');
        if ($route !== 'admin.product-modules.index') {
            $this->json($method, $url)->assertForbidden();
        }

        $this->actingAs(AdminUser::factory()->withPermissions(...$permissions)->create(), 'admin');
        $this->assertNotSame(403, $this->json($method, $url)->getStatusCode());
    }

    public function test_index_lists_the_modules_with_their_icon(): void
    {
        $module = ProductModule::factory()->create(['icon' => 'calculator']);

        $this->get(route('admin.product-modules.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('product-modules/Index')
                ->where('productModules.0.slug', $module->slug)
                ->where('productModules.0.iconSvg', Icons::svg('calculator'))
            );
    }

    public function test_form_offers_the_icon_gallery(): void
    {
        $this->get(route('admin.product-modules.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('product-modules/Form')
                ->where('productModule', null)
                ->has('iconFeatured', count(Icons::featured()))
            );
    }

    public function test_icon_must_come_from_the_gallery(): void
    {
        $this->post(route('admin.product-modules.store'), $this->payload(['icon' => 'svg/x.svg']))
            ->assertSessionHasErrors('icon');

        $this->post(route('admin.product-modules.store'), $this->payload(['icon' => null]))
            ->assertSessionHasErrors(['icon' => 'Elige un icono para el componente.']);

        $this->assertDatabaseCount('product_modules', 0);
    }

    public function test_slug_is_generated_from_the_name_and_numbered_when_repeated(): void
    {
        $this->post(route('admin.product-modules.store'), $this->payload(['name' => 'Planeación']))
            ->assertRedirect(route('admin.product-modules.index'))
            ->assertSessionHas('admin.status', 'Componente creado.');
        $this->post(route('admin.product-modules.store'), $this->payload(['name' => 'Planeación']));

        $this->assertSame(['planeacion', 'planeacion-2'], ProductModule::query()->orderBy('id')->pluck('slug')->all());
    }

    public function test_renaming_keeps_the_address_and_the_slug_cannot_be_forced(): void
    {
        $module = ProductModule::create($this->payload());

        $this->get(route('admin.product-modules.edit', $module))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('productModule.slug', 'componente-financiero'));

        $this->put(route('admin.product-modules.update', $module), $this->payload(['name' => 'Finanzas públicas', 'slug' => 'otro']))
            ->assertSessionHas('admin.status', 'Componente actualizado.');

        $module->refresh();
        $this->assertSame(['Finanzas públicas', 'componente-financiero'], [$module->name, $module->slug]);
    }

    /**
     * @return array{url: string, markdown: string}
     */
    private function uploadImage(string $name = 'tabla.png'): array
    {
        return $this->postJson(route('admin.product-modules.images.store'), ['image' => UploadedFile::fake()->image($name)])
            ->assertOk()
            ->json();
    }

    public function test_inserted_image_is_stored_with_a_relative_url_and_markdown(): void
    {
        $image = $this->uploadImage();

        $this->assertMatchesRegularExpression('#^/storage/product-modules/[A-Za-z0-9]+\.png$#', $image['url']);
        $this->assertSame('![tabla]('.$image['url'].')', $image['markdown']);
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $image['url']));
    }

    public function test_inserted_image_uses_its_file_name_as_description(): void
    {
        $this->assertStringStartsWith('![tabla presupuesto 2024](', $this->uploadImage('tabla_presupuesto-2024.png')['markdown']);
        $this->assertStringStartsWith('![Descripción de la imagen](', $this->uploadImage('().png')['markdown']);
    }

    public function test_insert_image_rejects_svg_and_non_images(): void
    {
        foreach ([UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml'), UploadedFile::fake()->create('acta.pdf', 5, 'application/pdf')] as $file) {
            $this->postJson(route('admin.product-modules.images.store'), ['image' => $file])
                ->assertUnprocessable()
                ->assertJsonPath('errors.image.0', 'La imagen debe ser JPG, PNG o WEBP.');
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_images_removed_from_the_content_are_deleted_on_save(): void
    {
        $kept = $this->uploadImage('a.png')['url'];
        $removed = $this->uploadImage('b.png')['url'];
        $module = ProductModule::create($this->payload(['content' => "![]({$kept})\n\n![]({$removed})"]));

        $this->put(route('admin.product-modules.update', $module), $this->payload(['content' => "![]({$kept})"]))
            ->assertSessionHasNoErrors();

        Storage::disk('public')->assertExists(str_replace('/storage/', '', $kept));
        Storage::disk('public')->assertMissing(str_replace('/storage/', '', $removed));
    }

    public function test_deleting_a_module_deletes_its_images_unless_another_uses_them(): void
    {
        $own = $this->uploadImage('a.png')['url'];
        $shared = $this->uploadImage('b.png')['url'];
        $module = ProductModule::create($this->payload(['content' => "![]({$own}) ![]({$shared})"]));
        ProductModule::create($this->payload(['name' => 'Otro', 'content' => "![]({$shared})"]));

        $this->delete(route('admin.product-modules.destroy', $module))
            ->assertSessionHas('admin.status', 'Componente eliminado.');

        $this->assertModelMissing($module);
        Storage::disk('public')->assertMissing(str_replace('/storage/', '', $own));
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $shared));
    }

    /** A file on the public disk under product-modules/ that is `$hours` old. */
    private function storedImage(string $name, int $hours): string
    {
        $disk = Storage::disk('public');
        $disk->put("product-modules/{$name}", 'png');
        touch($disk->path("product-modules/{$name}"), now()->subHours($hours)->getTimestamp());

        return "product-modules/{$name}";
    }

    public function test_each_upload_prunes_abandoned_images(): void
    {
        $abandoned = $this->storedImage('abandonada.png', 48);
        $recent = $this->storedImage('reciente.png', 1);

        $this->uploadImage();

        Storage::disk('public')->assertMissing($abandoned);
        Storage::disk('public')->assertExists($recent);
    }

    public function test_prune_command_deletes_old_unused_images(): void
    {
        $abandoned = $this->storedImage('abandonada.png', 48);
        $used = $this->storedImage('usada.png', 48);
        ProductModule::create($this->payload(['content' => "![](/storage/{$used})"]));

        $this->artisan('site:prune-product-module-images')
            ->expectsOutputToContain('Unused images deleted: 1')
            ->assertSuccessful();

        Storage::disk('public')->assertMissing($abandoned);
        Storage::disk('public')->assertExists($used);
    }

    public function test_prune_command_runs_daily_on_one_server(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'site:prune-product-module-images'));

        $this->assertNotNull($event);
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertTrue($event->onOneServer);
    }
}
