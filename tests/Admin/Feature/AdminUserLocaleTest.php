<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Each admin picks the panel's language in their profile (Spanish by
 * default); the public site and the other subapps keep the app locale.
 */
class AdminUserLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_users_default_to_spanish(): void
    {
        $this->assertSame('es', AdminUser::factory()->superAdmin()->create()->refresh()->locale);
    }

    public function test_user_can_switch_the_admin_to_english_from_their_profile(): void
    {
        $user = AdminUser::factory()->superAdmin()->create();

        $this->actingAs($user, 'admin')->patch(route('admin.profile.update'), [
            'name' => $user->name,
            'username' => $user->username,
            'locale' => 'en',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.profile.edit'));

        $this->assertSame('en', $user->refresh()->locale);
    }

    public function test_only_offered_languages_are_accepted(): void
    {
        $user = AdminUser::factory()->superAdmin()->create();

        $this->actingAs($user, 'admin')->patch(route('admin.profile.update'), [
            'name' => $user->name,
            'username' => $user->username,
            'locale' => 'fr',
        ])->assertSessionHasErrors('locale');

        $this->assertSame('es', $user->refresh()->locale);
    }

    public function test_admin_is_shown_in_the_users_language(): void
    {
        $english = AdminUser::factory()->superAdmin()->create(['locale' => 'en']);
        $spanish = AdminUser::factory()->superAdmin()->create();

        $this->actingAs($english, 'admin')->get(route('admin.entity-directory.index'))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'en')
                ->where('translations.Entidades', 'Entities')
                ->where('adminNav.groups.0.label', 'Entities')
                ->where('adminNav.groups.0.items.2.label', 'Entity levels'));

        $this->actingAs($spanish, 'admin')->get(route('admin.entity-directory.index'))
            ->assertOk()
            ->assertSee('<html lang="es-CO">', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'es')
                ->where('adminNav.groups.0.label', 'Entidades')
                ->where('translations.Profile', 'Perfil'));
    }

    public function test_the_previous_locale_is_restored_after_the_request(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(['locale' => 'en']), 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk();

        $this->assertSame('es_CO', App::getLocale());
    }

    public function test_english_validation_messages_use_english_field_names(): void
    {
        $user = AdminUser::factory()->superAdmin()->create(['locale' => 'en']);

        $this->actingAs($user, 'admin')->patch(route('admin.profile.update'), [
            'name' => '',
            'username' => $user->username,
        ])->assertSessionHasErrors(['name' => 'The name field is required.']);
    }

    public function test_public_site_stays_in_spanish_for_an_english_user(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(['locale' => 'en']), 'admin')
            ->get(route('site.home'))
            ->assertOk()
            ->assertDontSee('<html lang="en"', false);
    }
}
