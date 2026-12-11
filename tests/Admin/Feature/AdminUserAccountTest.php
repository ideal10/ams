<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AdminUserAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_users_have_an_optional_email_a_temporary_password_flag_and_a_last_sign_in(): void
    {
        foreach (['email', 'must_change_password', 'last_login_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('admin_users', $column), $column);
        }

        $user = AdminUser::factory()->create()->fresh();

        $this->assertNull($user->email);
        $this->assertFalse($user->must_change_password);
        $this->assertNull($user->last_login_at);
    }

    public function test_username_and_email_are_stored_lowercase_and_trimmed(): void
    {
        $user = AdminUser::factory()->create(['username' => '  Ana.Admin ', 'email' => ' Ana@Example.COM ']);

        $this->assertSame('ana.admin', $user->fresh()->username);
        $this->assertSame('ana@example.com', $user->fresh()->email);
    }

    public function test_an_empty_email_means_no_email(): void
    {
        $this->assertNull(AdminUser::factory()->create(['email' => '  '])->fresh()->email);
    }

    public function test_username_rules_reject_an_at_sign_short_values_and_taken_names(): void
    {
        $existing = AdminUser::factory()->create(['username' => 'ana']);

        $passes = fn (string $username, ?int $ignoreId = null): bool => Validator::make(
            ['username' => $username],
            ['username' => AdminUser::usernameRules($ignoreId)],
        )->passes();

        $this->assertTrue($passes('laura_g-1.x'));
        $this->assertFalse($passes('con@arroba'));
        $this->assertFalse($passes('ab'));
        $this->assertFalse($passes('con espacio'));
        $this->assertFalse($passes('ana'));
        $this->assertTrue($passes('ana', $existing->id));
    }

    public function test_email_rules_allow_none_and_reject_invalid_or_taken_addresses(): void
    {
        $existing = AdminUser::factory()->withEmail('ana@example.com')->create();

        $passes = fn (?string $email, ?int $ignoreId = null): bool => Validator::make(
            ['email' => $email],
            ['email' => AdminUser::emailRules($ignoreId)],
        )->passes();

        $this->assertTrue($passes(null));
        $this->assertTrue($passes('otra@example.com'));
        $this->assertFalse($passes('no-es-correo'));
        $this->assertFalse($passes('ana@example.com'));
        $this->assertTrue($passes('ana@example.com', $existing->id));
    }

    public function test_factory_states_set_the_email_and_the_temporary_password_flag(): void
    {
        $user = AdminUser::factory()->withEmail()->mustChangePassword()->create();

        $this->assertNotNull($user->email);
        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_signing_in_is_not_an_audited_change(): void
    {
        $user = AdminUser::factory()->create()->fresh();
        Activity::query()->delete();

        $user->forceFill(['last_login_at' => now()])->save();

        $this->assertSame(0, Activity::count());
    }
}
