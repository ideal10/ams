<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Site\Models\Service;
use App\Site\Support\Icons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Contenido → Servicios: the cards of the Site home's services grid, each
 * with an icon from the gallery.
 */
class ServiceControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'index' => ['GET', 'admin.services.index', 'services.view'],
            'create' => ['GET', 'admin.services.create', 'services.create'],
            'store' => ['POST', 'admin.services.store', 'services.create'],
            'edit' => ['GET', 'admin.services.edit', 'services.update'],
            'update' => ['PUT', 'admin.services.update', 'services.update'],
            'reorder' => ['POST', 'admin.services.reorder', 'services.update'],
            'destroy' => ['DELETE', 'admin.services.destroy', 'services.delete'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_each_route_needs_its_permission(string $method, string $route, string $permission): void
    {
        $url = route($route, app('router')->getRoutes()->getByName($route)->parameterNames() ? [Service::factory()->create()] : []);

        $this->actingAs(AdminUser::factory()->withPermissions('clients.view', 'clients.create', 'clients.update', 'clients.delete')->create(), 'admin')
            ->json($method, $url)
            ->assertForbidden();

        $this->actingAs(AdminUser::factory()->withPermissions($permission)->create(), 'admin');
        $this->assertNotSame(403, $this->json($method, $url)->getStatusCode());
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        auth('admin')->logout();

        $this->get(route('admin.services.index'))->assertRedirect(route('admin.login'));
    }

    public function test_index_lists_the_services_in_order_with_their_icon(): void
    {
        $second = Service::factory()->create(['name' => 'Bases de datos', 'svg' => 'database']);
        $first = Service::factory()->create(['name' => 'Contabilidad', 'svg' => 'calculator']);
        $second->update(['order' => 2]);
        $first->update(['order' => 1]);

        $this->get(route('admin.services.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('services/Index')
                ->where('services.0.id', $first->id)
                ->where('services.0.iconSvg', Icons::svg('calculator'))
                ->where('services.0.iconLabel', 'Calculadora')
                ->where('services.1.name', 'Bases de datos')
            );
    }

    public function test_form_offers_the_icon_gallery(): void
    {
        $this->get(route('admin.services.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('services/Form')
                ->where('service', null)
                ->where('iconSelected.key', null)
                ->has('iconFeatured', count(Icons::featured()))
            );
    }

    public function test_edit_preselects_the_current_icon(): void
    {
        $service = Service::factory()->create(['name' => 'Contabilidad', 'description' => 'Apoyo contable.', 'svg' => 'calculator']);

        $this->get(route('admin.services.edit', $service))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('services/Form')
                ->where('service.svg', 'calculator')
                ->where('iconSelected.key', 'calculator')
                ->where('iconSelected.svg', Icons::svg('calculator'))
            );
    }

    public function test_edit_does_not_preselect_an_unknown_icon(): void
    {
        $service = Service::factory()->create(['svg' => 'svg/code.svg']);

        $this->get(route('admin.services.edit', $service))
            ->assertInertia(fn (Assert $page) => $page
                ->where('iconSelected.key', null)
                ->where('iconSelected.svg', '')
            );
    }

    public function test_admin_can_create_a_service_with_a_gallery_icon(): void
    {
        $this->post(route('admin.services.store'), [
            'name' => 'Capacitación',
            'description' => 'Formación en herramientas.',
            'svg' => 'graduation-cap',
        ])
            ->assertRedirect(route('admin.services.index'))
            ->assertSessionHas('admin.status', 'Servicio creado.');

        $service = Service::sole();
        $this->assertSame('graduation-cap', $service->svg);
        $this->assertSame(1, $service->order);
    }

    public function test_icons_from_the_full_library_are_accepted(): void
    {
        $this->assertFalse(Icons::isFeatured('tractor'));

        $this->post(route('admin.services.store'), ['name' => 'Agro', 'description' => 'Campo.', 'svg' => 'tractor'])
            ->assertSessionHasNoErrors();

        $this->assertSame('tractor', Service::sole()->svg);
    }

    public function test_icon_must_come_from_the_gallery(): void
    {
        $this->post(route('admin.services.store'), [
            'name' => 'Capacitación',
            'description' => 'Formación en herramientas.',
            'svg' => 'svg/code.svg',
        ])->assertSessionHasErrors(['svg' => 'Elige uno de los iconos de la galería.']);

        $this->post(route('admin.services.store'), ['name' => 'Capacitación', 'description' => 'x'])
            ->assertSessionHasErrors(['svg' => 'Elige un icono para el servicio.']);

        $this->assertDatabaseCount('services', 0);
    }

    public function test_name_and_description_are_required(): void
    {
        $this->post(route('admin.services.store'), ['svg' => 'database'])
            ->assertSessionHasErrors(['name', 'description']);

        $this->assertDatabaseCount('services', 0);
    }

    public function test_admin_can_update_a_service_without_moving_it(): void
    {
        Service::factory()->create();
        $service = Service::factory()->create(['name' => 'Viejo', 'svg' => 'database']);

        $this->put(route('admin.services.update', $service), [
            'name' => 'Nuevo',
            'description' => 'Otra descripción.',
            'svg' => 'calculator',
        ])
            ->assertRedirect(route('admin.services.index'))
            ->assertSessionHas('admin.status', 'Servicio actualizado.');

        $service->refresh();
        $this->assertSame(['Nuevo', 'Otra descripción.', 'calculator', 2], [$service->name, $service->description, $service->svg, $service->order]);
    }

    public function test_admin_can_delete_a_service(): void
    {
        $service = Service::factory()->create();

        $this->delete(route('admin.services.destroy', $service))
            ->assertRedirect(route('admin.services.index'))
            ->assertSessionHas('admin.status', 'Servicio eliminado.');

        $this->assertModelMissing($service);
    }

    public function test_unknown_icon_falls_back_to_the_default(): void
    {
        $this->assertSame(Icons::svg(Icons::DEFAULT), Icons::svg('no-existe'));
    }
}
