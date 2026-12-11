<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Site\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Contacto → Mensajes de contacto: what visitors sent from the Site's form. */
class ContactMessageControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function message(array $attributes = []): ContactMessage
    {
        return ContactMessage::factory()->unread()->create($attributes + [
            'first_name' => 'Ana',
            'last_name' => 'Pérez',
            'organization' => 'Alcaldía de ejemplo',
            'phone' => '320 000 0000',
            'email' => 'ana@example.com',
            'message' => 'Necesitamos soporte.',
        ]);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'index' => ['GET', 'admin.contact-messages.index', 'contact-messages.view'],
            'show' => ['GET', 'admin.contact-messages.show', 'contact-messages.view'],
            'toggle read' => ['PATCH', 'admin.contact-messages.toggle-read', 'contact-messages.update'],
            'destroy' => ['DELETE', 'admin.contact-messages.destroy', 'contact-messages.delete'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_each_route_needs_its_permission(string $method, string $route, string $permission): void
    {
        $url = route($route, app('router')->getRoutes()->getByName($route)->parameterNames() ? [$this->message()] : []);

        $this->actingAs(AdminUser::factory()->withPermissions('services.view', 'privacy-policy.view')->create(), 'admin')
            ->json($method, $url)
            ->assertForbidden();

        $this->actingAs(AdminUser::factory()->withPermissions($permission)->create(), 'admin');
        $this->assertNotSame(403, $this->json($method, $url)->getStatusCode());
    }

    public function test_guests_are_sent_to_the_sign_in(): void
    {
        $this->get(route('admin.contact-messages.index'))->assertRedirect(route('admin.login'));
    }

    public function test_a_viewer_can_list_and_open_messages_and_opening_marks_it_read(): void
    {
        $message = $this->message();
        $this->message(['first_name' => 'Luis', 'organization' => 'Gobernación']);
        $this->actingAs(AdminUser::factory()->withPermissions('contact-messages.view')->create(), 'admin');

        $this->get(route('admin.contact-messages.index'))->assertInertia(fn (Assert $page) => $page
            ->component('contact-messages/Index')
            ->has('messages', 2)
            ->where('unread', 2)
            ->where('total', '2 mensajes')
            ->where('pagination', null)
        );

        $this->get(route('admin.contact-messages.index', ['q' => 'Gober']))
            ->assertInertia(fn (Assert $page) => $page->has('messages', 1)->where('messages.0.organization', 'Gobernación')->where('hasFilters', true));

        $this->get(route('admin.contact-messages.show', $message))->assertInertia(fn (Assert $page) => $page
            ->component('contact-messages/Show')
            ->where('message.email', 'ana@example.com')
            ->where('message.tel', 'tel:3200000000')
            ->where('message.whatsapp', 'https://wa.me/573200000000')
            ->where('message.mailto', 'mailto:ana@example.com?subject='.rawurlencode('Respuesta a tu mensaje a IDEAL.10'))
            ->where('consent', null)
        );
        $this->assertNotNull($message->fresh()->read_at);

        $this->get(route('admin.contact-messages.index', ['status' => 'unread']))
            ->assertInertia(fn (Assert $page) => $page->has('messages', 1)->where('unread', 1));
        $this->get(route('admin.contact-messages.index', ['status' => 'read']))
            ->assertInertia(fn (Assert $page) => $page->has('messages', 1)->where('messages.0.id', $message->id));

        // Viewing doesn't allow changing.
        $this->patchJson(route('admin.contact-messages.toggle-read', $message))->assertForbidden();
        $this->deleteJson(route('admin.contact-messages.destroy', $message))->assertForbidden();
    }

    public function test_the_status_filter_is_validated(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->get(route('admin.contact-messages.index', ['status' => 'archived']))
            ->assertSessionHasErrors('status');
    }

    public function test_landlines_and_short_numbers_get_no_whatsapp_link(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');

        $this->get(route('admin.contact-messages.show', $this->message(['phone' => '601 234 5678'])))
            ->assertInertia(fn (Assert $page) => $page->where('message.whatsapp', 'https://wa.me/6012345678'));
        $this->get(route('admin.contact-messages.show', $this->message(['phone' => '12345'])))
            ->assertInertia(fn (Assert $page) => $page->where('message.whatsapp', null));
    }

    public function test_the_sidebar_shows_the_unread_count(): void
    {
        $this->message();
        $this->message(['read_at' => now()]);

        $this->actingAs(AdminUser::factory()->withPermissions('contact-messages.view')->create(), 'admin')
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('adminNav.groups.0.label', 'Contacto')
                ->where('adminNav.groups.0.items.0.label', 'Mensajes de contacto')
                ->where('adminNav.groups.0.items.0.href', route('admin.contact-messages.index'))
                ->where('adminNav.groups.0.items.0.badge', 1)
            );
    }

    public function test_update_toggles_read_and_delete_removes(): void
    {
        $message = $this->message();
        $this->actingAs(AdminUser::factory()->withPermissions('contact-messages.view', 'contact-messages.update', 'contact-messages.delete')->create(), 'admin');

        $this->patch(route('admin.contact-messages.toggle-read', $message))
            ->assertRedirect(route('admin.contact-messages.index'))
            ->assertSessionHas('admin.status', 'Mensaje marcado como leído.');
        $this->assertNotNull($message->fresh()->read_at);

        $this->patch(route('admin.contact-messages.toggle-read', $message))->assertSessionHas('admin.status', 'Mensaje marcado como no leído.');
        $this->assertNull($message->fresh()->read_at);

        $this->delete(route('admin.contact-messages.destroy', $message))
            ->assertRedirect(route('admin.contact-messages.index'))
            ->assertSessionHas('admin.status', 'Mensaje eliminado.');
        $this->assertModelMissing($message);
    }

    public function test_deleting_is_audited_without_the_senders_data(): void
    {
        $admin = AdminUser::factory()->withPermissions('contact-messages.view', 'contact-messages.delete')->create(['name' => 'Laura']);
        $message = $this->message([
            'first_name' => 'María', 'last_name' => 'Rodríguez', 'organization' => 'Alcaldía de Ejemplo',
            'phone' => '3001234567', 'email' => 'maria@example.com', 'message' => 'Quiero una demostración',
        ]);

        $this->actingAs($admin, 'admin')->delete(route('admin.contact-messages.destroy', $message));

        $log = Activity::where('subject_type', 'contact_message')->sole();
        $this->assertSame('deleted', $log->event);
        $this->assertTrue($log->causer->is($admin));
        $this->assertSame('Alcaldía de Ejemplo', $log->properties['organization']);
        $logged = json_encode($log->attributesToArray(), JSON_UNESCAPED_UNICODE);
        foreach (['María', 'Rodríguez', '3001234567', 'maria@example.com', 'demostración'] as $personal) {
            $this->assertStringNotContainsString($personal, $logged);
        }
    }

    public function test_reading_a_message_is_not_audited(): void
    {
        $message = $this->message();

        $this->actingAs(AdminUser::factory()->withPermissions('contact-messages.view', 'contact-messages.update')->create(), 'admin')
            ->get(route('admin.contact-messages.show', $message));
        $this->patch(route('admin.contact-messages.toggle-read', $message));

        $this->assertSame(0, Activity::where('subject_type', 'contact_message')->count());
    }
}
