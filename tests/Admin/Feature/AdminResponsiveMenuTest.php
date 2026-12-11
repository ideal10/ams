<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Below lg the admin sidebar is an off-canvas drawer driven by AdminLayout.vue. */
class AdminResponsiveMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_button_opens_the_sidebar_drawer(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')->get(route('admin.dashboard'))->assertOk();

        // The hamburger opens it and the backdrop closes it.
        $layout = file_get_contents(resource_path('js/admin/layouts/AdminLayout.vue'));
        $this->assertStringContainsString('@click="menu = true"', $layout);
        $this->assertStringContainsString(':data-open="menu ? \'\' : undefined"', $layout);
        $this->assertStringContainsString('class="admin-backdrop" aria-hidden="true" @click="menu = false"', $layout);
        $this->assertStringNotContainsString('data-drawer-toggle', $layout);

        // The drawer's open state is styled by the shared admin shell CSS.
        $this->assertStringContainsString('.admin-sidebar[data-open]', file_get_contents(resource_path('css/ideal10/admin-shell.css')));
    }
}
