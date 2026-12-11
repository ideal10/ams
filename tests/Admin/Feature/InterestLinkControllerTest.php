<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Site\Models\InterestLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Contenido → Enlaces de interés: external links or uploaded files, listed on the Site. */
class InterestLinkControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'index' => ['GET', 'admin.interest-links.index', 'interest-links.view'],
            'create' => ['GET', 'admin.interest-links.create', 'interest-links.create'],
            'store' => ['POST', 'admin.interest-links.store', 'interest-links.create'],
            'edit' => ['GET', 'admin.interest-links.edit', 'interest-links.update'],
            'update' => ['PUT', 'admin.interest-links.update', 'interest-links.update'],
            'toggle' => ['PATCH', 'admin.interest-links.toggle', 'interest-links.update'],
            'reorder' => ['POST', 'admin.interest-links.reorder', 'interest-links.update'],
            'sort by title' => ['POST', 'admin.interest-links.sort-by-title', 'interest-links.update'],
            'destroy' => ['DELETE', 'admin.interest-links.destroy', 'interest-links.delete'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_each_route_needs_its_permission(string $method, string $route, string $permission): void
    {
        $url = route($route, app('router')->getRoutes()->getByName($route)->parameterNames() ? [InterestLink::factory()->create()] : []);

        $this->actingAs(AdminUser::factory()->withPermissions('services.view', 'services.create', 'services.update', 'services.delete')->create(), 'admin')
            ->json($method, $url)
            ->assertForbidden();

        $this->actingAs(AdminUser::factory()->withPermissions($permission)->create(), 'admin');
        $this->assertNotSame(403, $this->json($method, $url)->getStatusCode());
    }

    public function test_index_lists_links_and_files(): void
    {
        $external = InterestLink::factory()->create(['title' => 'DANE']);
        InterestLink::create(['title' => 'Formato', 'file' => 'interest-links/formato.pdf', 'original_name' => 'formato.pdf', 'active' => false]);

        $this->get(route('admin.interest-links.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('interest-links/Index')
                ->where('links.0.id', $external->id)
                ->where('links.0.isFile', false)
                ->where('links.1.isFile', true)
                ->where('links.1.active', false)
            );
    }

    public function test_admin_can_create_an_external_link(): void
    {
        $this->post(route('admin.interest-links.store'), ['title' => 'DANE', 'link_type' => 'external', 'url' => 'https://www.dane.gov.co'])
            ->assertRedirect(route('admin.interest-links.index'))
            ->assertSessionHas('admin.status', 'Enlace creado.');

        $link = InterestLink::sole();
        $this->assertSame('https://www.dane.gov.co', $link->url);
        $this->assertTrue($link->active);
        $this->assertFalse($link->isFile());
    }

    public function test_admin_can_upload_a_file(): void
    {
        $this->post(route('admin.interest-links.store'), [
            'title' => 'Formato',
            'link_type' => 'file',
            'file' => UploadedFile::fake()->create('formato.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $link = InterestLink::sole();
        $this->assertTrue($link->isFile());
        $this->assertSame('formato.pdf', $link->original_name);
        Storage::disk('public')->assertExists($link->file);
    }

    public function test_files_up_to_200_mb_of_the_allowed_types_only(): void
    {
        $this->post(route('admin.interest-links.store'), ['title' => 'Script', 'link_type' => 'file', 'file' => UploadedFile::fake()->create('x.exe', 10)])
            ->assertSessionHasErrors('file');

        $this->post(route('admin.interest-links.store'), ['title' => 'Grande', 'link_type' => 'file', 'file' => UploadedFile::fake()->create('big.zip', 200 * 1024 + 1)])
            ->assertSessionHasErrors('file');

        $this->post(route('admin.interest-links.store'), ['title' => 'Sin URL', 'link_type' => 'external'])
            ->assertSessionHasErrors('url');

        $this->assertDatabaseCount('interest_links', 0);
    }

    public function test_switching_to_a_file_needs_the_upload(): void
    {
        $link = InterestLink::factory()->create();

        $this->put(route('admin.interest-links.update', $link), ['title' => 'X', 'link_type' => 'file'])
            ->assertSessionHasErrors(['file' => 'Para cambiar el enlace a archivo, sube el archivo.']);
    }

    public function test_switching_a_file_to_a_url_deletes_the_file(): void
    {
        Storage::disk('public')->put('interest-links/formato.pdf', 'x');
        $link = InterestLink::create(['title' => 'Formato', 'file' => 'interest-links/formato.pdf', 'original_name' => 'formato.pdf']);

        $this->get(route('admin.interest-links.edit', $link))
            ->assertInertia(fn (Assert $page) => $page
                ->component('interest-links/Form')
                ->where('link.fileName', 'formato.pdf')
                ->where('link.downloadUrl', route('site.interest-links.download', $link))
            );

        $this->put(route('admin.interest-links.update', $link), ['title' => 'Formato', 'link_type' => 'file'])
            ->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists('interest-links/formato.pdf');

        $this->put(route('admin.interest-links.update', $link), ['title' => 'Formato', 'link_type' => 'external', 'url' => 'https://example.com'])
            ->assertSessionHas('admin.status', 'Enlace actualizado.');

        Storage::disk('public')->assertMissing('interest-links/formato.pdf');
        $this->assertNull($link->refresh()->file);
        $this->assertSame('https://example.com', $link->url);
    }

    public function test_toggle_hides_and_shows_a_link(): void
    {
        $link = InterestLink::factory()->create();

        $this->patch(route('admin.interest-links.toggle', $link))->assertRedirect(route('admin.interest-links.index'));
        $this->assertFalse($link->refresh()->active);

        $this->patch(route('admin.interest-links.toggle', $link));
        $this->assertTrue($link->refresh()->active);
    }

    public function test_sort_by_title_orders_every_link_and_logs_one_reorder(): void
    {
        $b = InterestLink::factory()->create(['title' => 'beta']);
        $a = InterestLink::factory()->create(['title' => 'Alfa']);
        $c = InterestLink::factory()->create(['title' => 'Gama']);
        Activity::query()->delete();

        $this->post(route('admin.interest-links.sort-by-title'))
            ->assertSessionHas('admin.status', 'Enlaces ordenados alfabéticamente.');
        $this->assertSame([1, 2, 3], [$a->fresh()->order, $b->fresh()->order, $c->fresh()->order]);

        $this->post(route('admin.interest-links.sort-by-title'), ['direction' => 'desc']);
        $this->assertSame([3, 2, 1], [$a->fresh()->order, $b->fresh()->order, $c->fresh()->order]);

        $this->assertSame(['Alfabético (A–Z)', 'Alfabético (Z–A)'], Activity::query()->orderBy('id')->get()->map(fn (Activity $activity) => $activity->getProperty('label'))->all());
        $this->assertSame(['reordered'], Activity::query()->distinct()->pluck('event')->all());
    }

    public function test_delete_removes_the_file(): void
    {
        Storage::disk('public')->put('interest-links/formato.pdf', 'x');
        $link = InterestLink::create(['title' => 'Formato', 'file' => 'interest-links/formato.pdf']);

        $this->delete(route('admin.interest-links.destroy', $link))
            ->assertSessionHas('admin.status', 'Enlace eliminado.');

        $this->assertModelMissing($link);
        Storage::disk('public')->assertMissing('interest-links/formato.pdf');
    }
}
