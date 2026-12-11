<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Site\Models\SupportPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Contenido → Teléfonos de contacto: WhatsApp or call numbers shown on the Site. */
class SupportPhoneControllerTest extends TestCase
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
            'index' => ['GET', 'admin.support-phones.index', 'support-phones.view'],
            'create' => ['GET', 'admin.support-phones.create', 'support-phones.create'],
            'store' => ['POST', 'admin.support-phones.store', 'support-phones.create'],
            'edit' => ['GET', 'admin.support-phones.edit', 'support-phones.update'],
            'update' => ['PUT', 'admin.support-phones.update', 'support-phones.update'],
            'toggle' => ['PATCH', 'admin.support-phones.toggle', 'support-phones.update'],
            'reorder' => ['POST', 'admin.support-phones.reorder', 'support-phones.update'],
            'destroy' => ['DELETE', 'admin.support-phones.destroy', 'support-phones.delete'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_each_route_needs_its_permission(string $method, string $route, string $permission): void
    {
        $url = route($route, app('router')->getRoutes()->getByName($route)->parameterNames() ? [SupportPhone::factory()->create()] : []);

        $this->actingAs(AdminUser::factory()->withPermissions('services.view', 'services.create', 'services.update', 'services.delete')->create(), 'admin')
            ->json($method, $url)
            ->assertForbidden();

        $this->actingAs(AdminUser::factory()->withPermissions($permission)->create(), 'admin');
        $this->assertNotSame(403, $this->json($method, $url)->getStatusCode());
    }

    public function test_index_shows_formatted_numbers(): void
    {
        SupportPhone::factory()->create(['number' => '3201234567', 'type' => 'whatsapp']);

        $this->get(route('admin.support-phones.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('support-phones/Index')
                ->where('phones.0.number', '320 123 4567')
                ->where('phones.0.isWhatsapp', true)
            );
    }

    public function test_number_is_stored_as_its_ten_digits(): void
    {
        $this->post(route('admin.support-phones.store'), ['number' => '+57 (320) 123-4567', 'type' => 'whatsapp'])
            ->assertRedirect(route('admin.support-phones.index'))
            ->assertSessionHas('admin.status', 'Número creado.');

        $this->assertSame('3201234567', SupportPhone::sole()->number);
    }

    public function test_landlines_are_accepted_for_calls_only(): void
    {
        $this->post(route('admin.support-phones.store'), ['number' => '601 234 5678', 'type' => 'whatsapp'])
            ->assertSessionHasErrors('type');

        $this->post(route('admin.support-phones.store'), ['number' => '601 234 5678', 'type' => 'dial'])
            ->assertSessionHasNoErrors();

        $this->assertSame('6012345678', SupportPhone::sole()->number);
    }

    public function test_numbers_must_be_colombian(): void
    {
        $this->post(route('admin.support-phones.store'), ['number' => '12345', 'type' => 'dial'])
            ->assertSessionHasErrors(['number' => 'Escribe un número colombiano de 10 dígitos: celular (3xx xxx xxxx) o fijo (60x xxx xxxx).']);

        $this->assertDatabaseCount('support_phones', 0);
    }

    public function test_admin_can_edit_toggle_and_delete_a_number(): void
    {
        $phone = SupportPhone::factory()->create(['number' => '3201234567']);

        $this->get(route('admin.support-phones.edit', $phone))
            ->assertInertia(fn (Assert $page) => $page->component('support-phones/Form')->where('phone.number', '320 123 4567'));

        $this->put(route('admin.support-phones.update', $phone), ['number' => '3109876543', 'type' => 'dial'])
            ->assertSessionHas('admin.status', 'Número actualizado.');
        $this->assertSame(['3109876543', 'dial'], [$phone->refresh()->number, $phone->type]);

        $this->patch(route('admin.support-phones.toggle', $phone));
        $this->assertFalse($phone->refresh()->active);

        $this->delete(route('admin.support-phones.destroy', $phone))
            ->assertSessionHas('admin.status', 'Número eliminado.');
        $this->assertModelMissing($phone);
    }
}
