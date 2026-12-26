<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Site\Models\Publication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PublicationControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.user_timezone' => 'America/Bogota']);
        // 11 p.m. in Bogotá is already the next day in UTC.
        $this->travelTo(Carbon::parse('2026-12-15 23:00', 'America/Bogota'));
    }

    private function payload(array $overrides = []): array
    {
        return [
            'title' => 'Cierre de vigencia 2026',
            'content' => "Recuerde **cerrar** los periodos.\n\n- Contabilidad\n- Tesorería",
            'link' => 'https://ideal-10.com/cierre',
            'starts_on' => '2026-12-15',
            'ends_on' => '2026-12-31',
            'importance' => 'urgent',
            ...$overrides,
        ];
    }

    public function test_the_list_shows_each_publications_status_newest_first(): void
    {
        Publication::create(['title' => 'Vencida', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
        Publication::create(['title' => 'Vigente', 'starts_on' => '2026-12-15']);
        Publication::create(['title' => 'Programada', 'starts_on' => '2026-12-20']);

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')->get(route('admin.publications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('publications/Index')
                ->where('publications.0.title', 'Programada')
                ->where('publications.0.status', 'scheduled')
                ->where('publications.1.title', 'Vigente')
                ->where('publications.1.status', 'active')
                ->where('publications.1.endsOn', null)
                ->where('publications.2.status', 'expired')
                ->missing('publications.3')
                ->missing('publications.0.published')
            );
    }

    public function test_a_new_publication_defaults_to_todays_date_in_the_display_timezone(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')->get(route('admin.publications.create'))
            ->assertInertia(fn (Assert $page) => $page->component('publications/Form')->where('today', '2026-12-15'));
    }

    public function test_a_publication_is_created_with_its_cover_and_audited(): void
    {
        Storage::fake('public');

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->post(route('admin.publications.store'), $this->payload(['image' => UploadedFile::fake()->image('cierre.jpg')]))
            ->assertRedirect(route('admin.publications.index'))
            ->assertSessionHas('admin.status', 'Publicación creada.');

        $publication = Publication::sole();
        $this->assertSame('Cierre de vigencia 2026', $publication->title);
        $this->assertSame('2026-12-31', $publication->ends_on->toDateString());
        $this->assertSame('urgent', $publication->importance);
        $this->assertSame('cierre.jpg', $publication->original_name);
        $this->assertStringStartsWith('publications/covers/', $publication->image);
        Storage::disk('public')->assertExists($publication->image);

        $log = Activity::where('subject_type', 'publication')->sole();
        $this->assertSame('created', $log->event);
        $this->assertSame('Cierre de vigencia 2026', $log->attribute_changes['attributes']['title']);
    }

    public function test_the_cover_is_replaced_removed_and_deleted_with_the_publication(): void
    {
        Storage::fake('public');
        $user = AdminUser::factory()->superAdmin()->create();
        $this->actingAs($user, 'admin')->post(route('admin.publications.store'), $this->payload(['image' => UploadedFile::fake()->image('uno.jpg')]));
        $publication = Publication::sole();
        $first = $publication->image;

        $this->actingAs($user, 'admin')->put(route('admin.publications.update', $publication), $this->payload(['image' => UploadedFile::fake()->image('dos.png')]))
            ->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($first);
        $second = $publication->refresh()->image;
        Storage::disk('public')->assertExists($second);
        $this->assertSame('dos.png', $publication->original_name);

        $this->actingAs($user, 'admin')->put(route('admin.publications.update', $publication), $this->payload(['title' => 'Sin portada']))
            ->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists($second);

        $this->actingAs($user, 'admin')->put(route('admin.publications.update', $publication), $this->payload(['remove_image' => true]));
        Storage::disk('public')->assertMissing($second);
        $this->assertNull($publication->refresh()->image);
        $this->assertNull($publication->original_name);

        $this->actingAs($user, 'admin')->put(route('admin.publications.update', $publication), $this->payload(['image' => UploadedFile::fake()->image('tres.png')]));
        $third = $publication->refresh()->image;
        $this->actingAs($user, 'admin')->delete(route('admin.publications.destroy', $publication))
            ->assertSessionHas('admin.status', 'Publicación eliminada.');
        $this->assertModelMissing($publication);
        Storage::disk('public')->assertMissing($third);
    }

    public function test_the_dates_and_link_are_validated(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');

        $this->post(route('admin.publications.store'), $this->payload(['ends_on' => '2026-12-01']))
            ->assertSessionHasErrors(['ends_on' => 'La fecha de fin no puede ser anterior a la de publicación.']);
        $this->post(route('admin.publications.store'), $this->payload(['starts_on' => '', 'link' => 'javascript:alert(1)', 'title' => '']))
            ->assertSessionHasErrors(['starts_on', 'link', 'title']);
        $this->post(route('admin.publications.store'), $this->payload(['importance' => 'critica']))
            ->assertSessionHasErrors('importance');
        $this->post(route('admin.publications.store'), $this->payload(['ends_on' => '', 'link' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull(Publication::sole()->ends_on);
        $this->assertNull(Publication::sole()->link);
    }

    public function test_a_new_publication_is_normal_and_the_editor_uploads_images(): void
    {
        Storage::fake('public');
        $publication = Publication::create(['title' => 'Aviso', 'starts_on' => '2026-12-15']);
        $this->assertSame('normal', $publication->refresh()->importance);
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');

        // Back to the real clock: the upload prunes unused images older than a day by file time.
        $this->travelBack();
        $url = $this->post(route('admin.publications.images.store'), ['image' => UploadedFile::fake()->image('paso.png')])
            ->assertOk()->json('url');
        $this->assertStringStartsWith('/storage/publications/', $url);
        Storage::disk('public')->assertExists(substr($url, strlen('/storage/')));
    }

    public function test_permissions_follow_the_roles_matrix(): void
    {
        $publication = Publication::create(['title' => 'Aviso', 'starts_on' => '2026-12-15']);
        $this->actingAs(AdminUser::factory()->withPermissions('publications.view')->create(), 'admin');

        $this->get(route('admin.publications.index'))->assertOk();
        $this->get(route('admin.publications.create'))->assertForbidden();
        $this->post(route('admin.publications.store'), $this->payload())->assertForbidden();
        $this->put(route('admin.publications.update', $publication), $this->payload())->assertForbidden();
        $this->delete(route('admin.publications.destroy', $publication))->assertForbidden();
        $this->post(route('admin.publications.images.store'), [])->assertForbidden();
    }

    public function test_the_section_sits_under_financiero_after_ayuda(): void
    {
        $this->actingAs(AdminUser::factory()->withPermissions('help.view', 'publications.view')->create(), 'admin')
            ->get(route('admin.publications.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('adminNav.groups.0.label', 'Financiero')
                ->where('adminNav.groups.0.items.1.label', 'Publicaciones')
                ->where('adminNav.groups.0.items.1.active', true)
            );
    }
}
