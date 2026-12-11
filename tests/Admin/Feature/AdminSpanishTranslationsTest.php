<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The panel is used in Spanish: the auth screens' English keys and the
 * validation messages are translated (lang/es.json, lang/es_CO).
 */
class AdminSpanishTranslationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_is_in_spanish(): void
    {
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/Login')
                ->where('locale', 'es')
                ->where('translations.Remember me', 'Mantener sesión activa')
                ->where('translations.Forgot your password?', '¿Olvidó su contraseña?')
                ->where('translations.Log in', 'Iniciar sesión'));
    }

    public function test_failed_login_message_is_in_spanish(): void
    {
        AdminUser::factory()->create(['username' => 'admin']);

        $this->post(route('admin.login.store'), ['username' => 'admin', 'password' => 'incorrecta'])
            ->assertSessionHasErrors(['username' => 'Estas credenciales no coinciden con nuestros registros.']);
    }

    public function test_admin_user_menu_is_in_spanish(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('translations.Profile', 'Perfil')
                ->where('translations.Log Out', 'Finalizar sesión'));
    }
}
