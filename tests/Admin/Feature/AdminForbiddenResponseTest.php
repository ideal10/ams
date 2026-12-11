<?php

namespace Tests\Admin\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A 403 on an Admin page reached through Inertia becomes a redirect back with
 * the `admin.error` flash; other requests keep the plain 403.
 */
class AdminForbiddenResponseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['admin.web', 'auth:admin'])->prefix('admin/testing')->name('admin.testing.')->group(function () {
            Route::get('spatie', fn () => 'ok')->middleware('permission:services.update,admin')->name('spatie');
            Route::get('gate', fn () => abort(403))->name('gate');
            Route::get('own-message', fn () => abort(403, 'No puedes eliminar tu propia cuenta.'))->name('own-message');
        });

        Route::middleware('web')->get('testing/not-admin', fn () => abort(403))->name('testing.not-admin');
    }

    public function test_a_missing_permission_on_an_inertia_visit_goes_back_with_a_flash(): void
    {
        $this->actingAs(AdminUser::factory()->withPermissions('services.view')->create(), 'admin')
            ->from('/admin')
            ->get('/admin/testing/spatie', $this->inertiaHeaders())
            ->assertRedirect('/admin')
            ->assertSessionHas('admin.error', 'No tienes permiso para esta acción.');
    }

    public function test_the_route_middleware_lets_holders_and_super_admins_through(): void
    {
        $this->actingAs(AdminUser::factory()->withPermissions('services.update')->create(), 'admin')
            ->get('/admin/testing/spatie')
            ->assertOk();

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->get('/admin/testing/spatie')
            ->assertOk();
    }

    public function test_a_plain_abort_gets_the_generic_message_and_an_own_message_is_kept(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')->from('/admin');

        $this->get('/admin/testing/gate', $this->inertiaHeaders())
            ->assertRedirect('/admin')
            ->assertSessionHas('admin.error', 'No tienes permiso para esta acción.');

        $this->get('/admin/testing/own-message', $this->inertiaHeaders())
            ->assertRedirect('/admin')
            ->assertSessionHas('admin.error', 'No puedes eliminar tu propia cuenta.');
    }

    public function test_full_page_loads_and_other_subapps_keep_the_403(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');

        $this->get('/admin/testing/spatie')->assertForbidden();
        $this->get('/testing/not-admin', $this->inertiaHeaders())->assertForbidden();
    }

    public function test_a_forbidden_form_submission_also_goes_back(): void
    {
        Route::middleware(['admin.web', 'auth:admin'])->post('admin/testing/save', fn () => 'ok')
            ->middleware('permission:services.update,admin')->name('admin.testing.save');

        $this->actingAs(AdminUser::factory()->withPermissions('services.view')->create(), 'admin')
            ->from('/admin/services')
            ->post('/admin/testing/save', [], $this->inertiaHeaders())
            ->assertRedirect('/admin/services')
            ->assertSessionHas('admin.error', 'No tienes permiso para esta acción.');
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
