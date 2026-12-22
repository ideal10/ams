<?php

namespace Tests\Admin\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AdminUser;
use App\Providers\AuthServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Telescope\Telescope;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Each existing Admin section asks for its permission (roles matrix):
 * 403 for JSON and full page loads, a flash and a redirect back for Inertia
 * visits.
 */
class AdminRouteGatingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function pages(): array
    {
        return [
            'entity directory' => ['admin.entity-directory.index', 'entities.view'],
            'tenants' => ['admin.tenants.index', 'entities.view'],
            'tenant features' => ['admin.tenant-features.index', 'tenant-features.view'],
            'entities create' => ['admin.entities.create', 'entities.create'],
            'entity levels' => ['admin.entity-levels.index', 'entity-levels.view'],
            'payment settings' => ['admin.electronic-payment-settings.index', 'electronic-payment-settings.view'],
            'payment settings create' => ['admin.electronic-payment-settings.create', 'electronic-payment-settings.create'],
            'financiero bridge' => ['admin.financiero-bridge.index', 'financiero-bridge.view'],
        ];
    }

    #[DataProvider('pages')]
    public function test_a_page_needs_its_permission(string $route, string $permission): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');

        $this->get(route($route))->assertForbidden();
        $this->getJson(route($route))->assertForbidden();
        $this->from(route('admin.dashboard'))->get(route($route), $this->inertiaHeaders())
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('admin.error', 'No tienes permiso para esta acción.');

        $this->actingAs(AdminUser::factory()->withPermissions($permission)->create(), 'admin')
            ->get(route($route))
            ->assertOk();
    }

    public function test_viewing_a_section_does_not_allow_changing_it(): void
    {
        $this->actingAs(AdminUser::factory()->withPermissions('entities.view', 'entity-levels.view', 'electronic-payment-settings.view', 'financiero-bridge.view')->create(), 'admin');

        $this->postJson(route('admin.entities.store'), [])->assertForbidden();
        $this->postJson(route('admin.entity-levels.store'), [])->assertForbidden();
        $this->postJson(route('admin.electronic-payment-settings.store'), [])->assertForbidden();

        // Routes with a {tenant} resolve it first (404 for an unknown one), so
        // their permission is checked on the route itself.
        foreach (['api-token', 'check', 'mint-token'] as $action) {
            $this->assertContains('permission:financiero-bridge.update,admin', app('router')->getRoutes()->getByName("admin.financiero-bridge.{$action}")->gatherMiddleware());
        }
        $this->assertContains('permission:electronic-payment-settings.update,admin', app('router')->getRoutes()->getByName('admin.electronic-payment-settings.update')->gatherMiddleware());
        $this->assertContains('permission:electronic-payment-settings.delete,admin', app('router')->getRoutes()->getByName('admin.electronic-payment-settings.destroy')->gatherMiddleware());
        $this->assertContains('permission:entities.update,admin', app('router')->getRoutes()->getByName('admin.tenants.update')->gatherMiddleware());
    }

    public function test_the_dashboard_and_profile_need_no_permission(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');

        $this->get(route('admin.dashboard'))->assertOk();
        $this->get(route('admin.profile.edit'))->assertOk();
    }

    public function test_tenants_are_only_listed_and_saved_on_their_own(): void
    {
        $this->assertTrue(app('router')->has('admin.tenants.index'));

        foreach (['show', 'create', 'store', 'destroy'] as $action) {
            $this->assertFalse(app('router')->has("admin.tenants.{$action}"), "admin.tenants.{$action}");
        }

        $this->assertFalse(app('router')->has('admin.entities.show'));
        $this->assertFalse(app('router')->has('admin.entities.index'));
    }

    public function test_pulse_and_telescope_need_the_monitoring_permission(): void
    {
        $plain = AdminUser::factory()->withPermissions('entities.view')->create();
        $monitor = AdminUser::factory()->withPermissions('monitoring.view')->create();
        $super = AdminUser::factory()->superAdmin()->create();

        $this->assertFalse(AuthServiceProvider::canMonitor(null));
        $this->assertFalse(AuthServiceProvider::canMonitor($plain));
        $this->assertTrue(AuthServiceProvider::canMonitor($monitor));
        $this->assertTrue(AuthServiceProvider::canMonitor($super));

        $this->actingAs($plain, 'admin');
        $this->assertFalse(Gate::allows('viewPulse'));
        $this->assertFalse(Telescope::check(Request::create('/admin/telescope')->setUserResolver(fn ($guard = null) => $plain)));

        $this->actingAs($monitor, 'admin');
        $this->assertTrue(Gate::allows('viewPulse'));
        $this->assertTrue(Telescope::check(Request::create('/admin/telescope')->setUserResolver(fn ($guard = null) => $monitor)));
    }

    /**
     * @return array<string, string>
     */
    private function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ];
    }
}
