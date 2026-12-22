<?php

namespace Tests\Admin\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** What every Admin page receives: the user, their permissions, the sidebar and the translations. */
class AdminSharedPropsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_greets_the_signed_in_user(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 11)->setTime(15, 0));
        $user = AdminUser::factory()->superAdmin()->withEmail('ana@example.com')->create(['name' => 'Ana', 'username' => 'ana']);

        $this->actingAs($user, 'admin')->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('today', '11/12/2026')
                ->where('auth.user', [
                    'id' => $user->id,
                    'name' => 'Ana',
                    'username' => 'ana',
                    'email' => 'ana@example.com',
                    'locale' => 'es',
                    'mustChangePassword' => false,
                    'isSuperAdmin' => true,
                ])
                ->where('auth.can', ['*'])
                ->where('locale', 'es')
                ->has('translations')
                ->where('temporaryPassword', null)
                ->where('adminNav.home.href', route('admin.dashboard'))
                ->where('adminNav.home.active', true));
    }

    public function test_other_admins_get_their_permission_names(): void
    {
        $user = AdminUser::factory()->withPermissions('entities.view', 'entities.create')->create();

        $this->actingAs($user, 'admin')->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.isSuperAdmin', false)
                ->where('auth.can', fn ($can) => collect($can)->sort()->values()->all() === ['entities.create', 'entities.view']));
    }

    public function test_the_sidebar_only_lists_sections_the_user_may_open(): void
    {
        $user = AdminUser::factory()->withPermissions('entities.view')->create();

        $this->actingAs($user, 'admin')->get(route('admin.entity-directory.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('adminNav.home.active', false)
                ->has('adminNav.groups', 1)
                ->where('adminNav.groups.0.label', 'Entidades')
                // The directory, and Tenants, which shares the entities' permissions.
                ->has('adminNav.groups.0.items', 2)
                ->where('adminNav.groups.0.items.1.label', 'Tenants')
                ->where('adminNav.groups.0.items.1.active', false)
                ->where('adminNav.groups.0.items.0', [
                    'label' => 'Directorio de entidades',
                    'icon' => 'squares',
                    'href' => route('admin.entity-directory.index'),
                    'active' => true,
                    'badge' => null,
                    'external' => false,
                ]));
    }

    public function test_sections_whose_pages_are_not_built_yet_are_left_out(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('adminNav.groups', function ($groups) {
                $labels = collect($groups)->pluck('items')->flatten(1)->pluck('label')->all();

                // Built: the AMS sections, the ported content and system sections, and Pulse.
                $this->assertContains('Directorio de entidades', $labels);
                $this->assertContains('Servicios', $labels);
                $this->assertContains('Usuarios', $labels);
                $this->assertContains('Auditoría', $labels);
                $this->assertContains('Niveles de entidad', $labels);
                $this->assertContains('Pagos electrónicos', $labels);
                $this->assertContains('Puente Financiero', $labels);
                $this->assertContains('Monitoreo', $labels);
                $this->assertContains('Mensajes de contacto', $labels);
                $this->assertContains('Política de datos', $labels);

                $monitoring = collect($groups)->pluck('items')->flatten(1)->firstWhere('label', 'Monitoreo');
                $this->assertTrue($monitoring['external']);

                return true;
            }));
    }

    public function test_guests_get_no_user_and_no_sidebar(): void
    {
        $this->get(route('admin.login'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth', ['user' => null, 'can' => []])
                ->where('adminNav', null));
    }

    public function test_status_and_temporary_password_flashes_are_shared(): void
    {
        $flash = ['name' => 'Luis', 'username' => 'luis', 'password' => 'verde-1234', 'email' => null, 'emailed' => false];

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->withSession(['admin.status' => 'Guardado.', 'admin.temporaryPassword' => $flash])
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('flash.status', 'Guardado.')
                ->where('temporaryPassword', $flash));
    }

    public function test_the_asset_version_is_the_admins_own(): void
    {
        $this->assertStringEndsWith('-admin', (string) app(HandleInertiaRequests::class)->version(Request::create('/admin')));
    }
}
