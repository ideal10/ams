<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_super_admin_who_signs_in_with_the_username(): void
    {
        $this->artisan('app:create-admin-user', ['name' => 'Ana Admin', 'username' => ' Ana ', 'password' => 'clave-segura'])
            ->expectsOutputToContain('Admin user ana created')
            ->assertSuccessful();

        $user = AdminUser::where('username', 'ana')->sole();
        $this->assertSame('Ana Admin', $user->name);
        $this->assertNull($user->email);
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('clave-segura', $user->password));
        $this->assertTrue($user->isSuperAdmin());
    }

    public function test_it_keeps_the_optional_email(): void
    {
        $this->artisan('app:create-admin-user', ['name' => 'Ana', 'username' => 'ana', 'password' => 'clave-segura', '--email' => ' Ana@Example.com '])
            ->assertSuccessful();

        $this->assertSame('ana@example.com', AdminUser::where('username', 'ana')->value('email'));
    }

    public function test_it_prompts_for_missing_arguments(): void
    {
        $this->artisan('app:create-admin-user')
            ->expectsQuestion('What should the account be named?', 'Ana')
            ->expectsQuestion('What should the account\'s username be?', 'ana')
            ->expectsQuestion('What should the account\'s password be?', 'clave-segura')
            ->assertSuccessful();

        $this->assertTrue(AdminUser::where('username', 'ana')->sole()->isSuperAdmin());
    }

    public function test_it_rejects_a_taken_or_invalid_username_email_or_password(): void
    {
        AdminUser::factory()->withEmail('ana@example.com')->create(['username' => 'ana']);

        $this->artisan('app:create-admin-user', ['name' => 'X', 'username' => 'ana', 'password' => 'clave-segura'])->assertFailed();
        $this->artisan('app:create-admin-user', ['name' => 'X', 'username' => 'con@arroba', 'password' => 'clave-segura'])->assertFailed();
        $this->artisan('app:create-admin-user', ['name' => 'X', 'username' => 'otra', 'password' => 'clave-segura', '--email' => 'ana@example.com'])->assertFailed();
        $this->artisan('app:create-admin-user', ['name' => 'X', 'username' => 'otra', 'password' => 'corta'])->assertFailed();

        $this->assertSame(1, AdminUser::count());
    }
}
