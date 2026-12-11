<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The browser tab says which admin page you are on: "Entidades · Admin · IDEAL.10". */
class AdminTabTitleTest extends TestCase
{
    use RefreshDatabase;

    public function test_tab_title_names_the_page_and_the_admin(): void
    {
        $user = AdminUser::factory()->superAdmin()->create();

        $this->actingAs($user, 'admin')->get(route('admin.dashboard'))
            ->assertSee('<title data-inertia>Admin · IDEAL.10</title>', false);

        // Vue pages name the tab from their heading (PageHeader.vue + admin.ts).
        $entry = file_get_contents(resource_path('js/admin.ts'));
        $this->assertStringContainsString('`${title} · Admin · IDEAL.10`', $entry);
        $this->assertStringContainsString("'Admin · IDEAL.10'", $entry);

        $this->actingAs($user, 'admin')->get(route('admin.profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->component('profile/Edit'));
    }

    public function test_public_pages_keep_their_own_title(): void
    {
        $this->get(route('site.home'))->assertDontSee('· Admin ·', false);
    }
}
