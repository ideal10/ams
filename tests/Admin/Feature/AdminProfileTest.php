<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Each admin edits their own name, email, language and password at /admin/profile. */
class AdminProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = AdminUser::factory()->superAdmin()->withEmail('ana@example.com')->create(['name' => 'Ana', 'username' => 'ana']);

        $this->actingAs($user, 'admin')->get(route('admin.profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('profile/Edit')
                ->where('user', ['name' => 'Ana', 'username' => 'ana', 'email' => 'ana@example.com', 'locale' => 'es'])
                ->where('canChangeUsername', true)
                ->where('locales', ['es' => 'Español', 'en' => 'English']));
    }

    public function test_any_admin_can_open_their_profile_without_permissions(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin')->get(route('admin.profile.edit'))->assertOk();
    }

    public function test_guests_are_sent_to_the_login(): void
    {
        $this->get(route('admin.profile.edit'))->assertRedirect(route('admin.login'));
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = AdminUser::factory()->superAdmin()->create();

        $this->actingAs($user, 'admin')
            ->patch(route('admin.profile.update'), [
                'name' => 'Test User',
                'username' => $user->username,
                'email' => 'Test@Example.com',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
    }

    public function test_the_email_can_be_left_empty(): void
    {
        $user = AdminUser::factory()->superAdmin()->withEmail()->create();

        $this->actingAs($user, 'admin')
            ->patch(route('admin.profile.update'), ['name' => $user->name, 'username' => $user->username, 'email' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($user->refresh()->email);
    }

    public function test_the_email_must_not_belong_to_another_admin(): void
    {
        AdminUser::factory()->withEmail('otra@example.com')->create();
        $user = AdminUser::factory()->superAdmin()->create();

        $this->actingAs($user, 'admin')
            ->patch(route('admin.profile.update'), ['name' => $user->name, 'username' => $user->username, 'email' => 'otra@example.com'])
            ->assertSessionHasErrors('email');
    }

    public function test_users_cannot_delete_their_own_account_from_profile(): void
    {
        $user = AdminUser::factory()->superAdmin()->create();

        $this->actingAs($user, 'admin')->delete(route('admin.profile.update'))->assertMethodNotAllowed();

        $this->assertNotNull($user->fresh());
    }

    public function test_users_cannot_change_their_own_username(): void
    {
        $user = AdminUser::factory()->withPermissions('entities.view')->create(['username' => 'ana']);

        $this->actingAs($user, 'admin')->get(route('admin.profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('canChangeUsername', false));

        $this->actingAs($user, 'admin')
            ->patch(route('admin.profile.update'), ['name' => 'Ana Nueva', 'username' => 'otra'])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('ana', $user->username);
        $this->assertSame('Ana Nueva', $user->name);
    }

    public function test_a_super_admin_can_change_their_own_username(): void
    {
        $user = AdminUser::factory()->superAdmin()->create();

        $this->actingAs($user, 'admin')
            ->patch(route('admin.profile.update'), ['name' => $user->name, 'username' => 'jefe'])
            ->assertSessionHasNoErrors();

        $this->assertSame('jefe', $user->refresh()->username);
    }
}
