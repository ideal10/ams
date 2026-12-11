<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Models\Entity;
use App\Site\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Contenido → Clientes: the logos of the Site home grid and the "Nosotros"
 * carousel, also used by entities and their links without a logo.
 */
class ClientControllerTest extends TestCase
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
            'index' => ['GET', 'admin.clients.index', 'clients.view'],
            'create' => ['GET', 'admin.clients.create', 'clients.create'],
            'store' => ['POST', 'admin.clients.store', 'clients.create'],
            'edit' => ['GET', 'admin.clients.edit', 'clients.update'],
            'update' => ['PUT', 'admin.clients.update', 'clients.update'],
            'reorder' => ['POST', 'admin.clients.reorder', 'clients.update'],
            'destroy' => ['DELETE', 'admin.clients.destroy', 'clients.delete'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_each_route_needs_its_permission(string $method, string $route, string $permission): void
    {
        Storage::fake('public');
        $url = route($route, app('router')->getRoutes()->getByName($route)->parameterNames() ? [Client::factory()->create()] : []);

        $this->actingAs(AdminUser::factory()->withPermissions('services.view', 'services.create', 'services.update', 'services.delete')->create(), 'admin')
            ->json($method, $url)
            ->assertForbidden();

        $this->actingAs(AdminUser::factory()->withPermissions($permission)->create(), 'admin');
        $this->assertNotSame(403, $this->json($method, $url)->getStatusCode());
    }

    private function client(string $name, int $order): Client
    {
        return Client::factory()->create(['name' => $name, 'img' => "clients/{$order}.png", 'order' => $order]);
    }

    public function test_index_lists_the_clients_in_order(): void
    {
        Storage::fake('public');
        $second = $this->client('Aguas del Castillo', 2);
        $first = $this->client('Alcaldía de Cubarral', 1);
        $first->update(['extra' => true]);

        $this->get(route('admin.clients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('clients/Index')
                ->where('clients.0.id', $first->id)
                ->where('clients.0.extra', true)
                ->where('clients.0.img', Storage::disk('public')->url('clients/1.png'))
                ->where('clients.1.id', $second->id)
            );
    }

    public function test_delete_warns_which_entities_lose_the_clients_logo(): void
    {
        $used = $this->client('Alcaldía de Cubarral', 1);
        $unused = $this->client('Aguas del Castillo', 2);
        $entity = Entity::factory()->create(['name' => 'Alcaldía de Cubarral', 'client_id' => $used->id]);
        $entity->links()->create(['name' => 'Concejo', 'href' => 'https://cubarralc.ideal-10.com', 'order' => 1, 'client_id' => $used->id]);

        $this->get(route('admin.clients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clients.0.deleteWarning', 'Este cliente se usa como logo en 2 entidades o subentidades: Alcaldía de Cubarral, Concejo (Alcaldía de Cubarral). Al eliminarlo, se quedarán sin logo.')
                ->where('clients.1.id', $unused->id)
                ->where('clients.1.deleteWarning', null)
            );
    }

    public function test_delete_warning_lists_at_most_three_names(): void
    {
        $client = $this->client('Alcaldía de Cubarral', 1);

        foreach (['Uno', 'Dos', 'Tres', 'Cuatro', 'Cinco'] as $name) {
            Entity::factory()->create(['name' => $name, 'client_id' => $client->id]);
        }

        $this->get(route('admin.clients.index'))
            ->assertInertia(fn (Assert $page) => $page->where('clients.0.deleteWarning', fn (string $warning) => str_contains($warning, '5 entidades o subentidades: Uno, Dos, Tres y 2 más.')));
    }

    public function test_delete_warning_singular_and_english(): void
    {
        $client = $this->client('Alcaldía de Cubarral', 1);
        Entity::factory()->create(['name' => 'Alcaldía de Cubarral', 'client_id' => $client->id]);

        $this->get(route('admin.clients.index'))
            ->assertInertia(fn (Assert $page) => $page->where('clients.0.deleteWarning', fn (string $warning) => str_contains($warning, 'se usa como logo en 1 entidad o subentidad: Alcaldía de Cubarral. Al eliminarlo, se quedará sin logo.')));

        $this->actingAs(AdminUser::factory()->superAdmin()->create(['locale' => 'en']), 'admin')
            ->get(route('admin.clients.index'))
            ->assertInertia(fn (Assert $page) => $page->where('clients.0.deleteWarning', 'This client is used as the logo of 1 entity or sub-entity: Alcaldía de Cubarral. Deleting it will leave it without a logo.'));
    }

    public function test_uploaded_logo_is_stored_as_a_path_and_replaced_on_update(): void
    {
        Storage::fake('public');

        $this->post(route('admin.clients.store'), [
            'name' => 'Alcaldia de Cubarral',
            'image' => UploadedFile::fake()->image('cubarral.png'),
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.clients.index'));

        $client = Client::sole();
        $old = $client->img;
        $this->assertStringStartsWith('clients/', $old);
        $this->assertSame('cubarral.png', $client->original_name);
        $this->assertFalse($client->extra);
        $this->assertSame(Storage::disk('public')->url($old), $client->img_url);
        Storage::disk('public')->assertExists($old);

        $this->put(route('admin.clients.update', $client), [
            'name' => 'Alcaldia de Cubarral',
            'image' => UploadedFile::fake()->image('nuevo.png'),
        ])->assertSessionHasNoErrors();

        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($client->refresh()->img);
        $this->assertSame('nuevo.png', $client->original_name);

        $this->delete(route('admin.clients.destroy', $client))->assertRedirect(route('admin.clients.index'));

        Storage::disk('public')->assertMissing($client->img);
        $this->assertModelMissing($client);
    }

    public function test_updating_without_a_new_logo_keeps_the_current_one(): void
    {
        Storage::fake('public');
        $client = Client::factory()->create(['img' => UploadedFile::fake()->image('a.png')->store('clients', 'public')]);

        $this->put(route('admin.clients.update', $client), ['name' => 'Renombrado', 'extra' => true])
            ->assertSessionHasNoErrors();

        $client->refresh();
        $this->assertSame('Renombrado', $client->name);
        $this->assertTrue($client->extra);
        Storage::disk('public')->assertExists($client->img);
    }

    public function test_a_new_client_needs_a_logo_image(): void
    {
        Storage::fake('public');

        $this->post(route('admin.clients.store'), ['name' => 'Sin logo'])->assertSessionHasErrors('image');
        $this->post(route('admin.clients.store'), [
            'name' => 'Acta',
            'image' => UploadedFile::fake()->create('acta.pdf', 5, 'application/pdf'),
        ])->assertSessionHasErrors('image');

        $this->assertDatabaseCount('clients', 0);
    }

    public function test_edit_shows_the_logo_and_its_file_name(): void
    {
        Storage::fake('public');
        $client = Client::factory()->create(['img' => 'clients/abc.png', 'original_name' => 'logo.png']);

        $this->get(route('admin.clients.edit', $client))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('clients/Form')
                ->where('client.img', Storage::disk('public')->url('clients/abc.png'))
                ->where('client.fileName', 'logo.png')
            );
    }
}
