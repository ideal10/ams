<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use Illuminate\Auth\Events\Failed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Signing in to the Admin with the username (or the account's email), and
 * the audit trail of sign-ins, sign-outs and failed attempts.
 */
class AuthenticatedSessionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get(route('admin.login'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('auth/Login')
            ->where('canResetPassword', true)
            ->where('auth.user', null)
            ->where('adminNav', null));
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = AdminUser::factory()->create([
            'username' => 'jdoe',
            'password' => bcrypt('password'),
        ]);

        $response = $this->post(route('admin.login.store'), [
            'username' => 'jdoe',
            'password' => 'password',
        ]);

        $this->assertTrue(Auth::guard('admin')->check());
        $this->assertTrue(Auth::guard('admin')->user()->is($user));
        $response->assertRedirect(route('admin.dashboard'));
    }

    public function test_the_username_is_matched_ignoring_case_and_spaces(): void
    {
        $user = AdminUser::factory()->create(['username' => 'Omar.G']);

        $this->post(route('admin.login.store'), ['username' => ' OMAR.G ', 'password' => 'password']);

        $this->assertAuthenticatedAs($user, 'admin');
    }

    public function test_users_can_also_sign_in_with_their_email(): void
    {
        $user = AdminUser::factory()->withEmail('ana@example.com')->create();

        $this->post(route('admin.login.store'), ['username' => 'ANA@example.com', 'password' => 'password']);

        $this->assertAuthenticatedAs($user, 'admin');
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        AdminUser::factory()->create([
            'username' => 'jdoe',
            'password' => bcrypt('password'),
        ]);

        $response = $this->post(route('admin.login.store'), [
            'username' => 'jdoe',
            'password' => 'wrong-password',
        ]);

        $this->assertGuest('admin');
        $response->assertRedirect();
        $response->assertSessionHasErrors(['username' => 'Estas credenciales no coinciden con nuestros registros.']);
    }

    public function test_signing_in_records_the_last_login_and_an_activity(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 15:00:00', 'UTC'));
        $user = AdminUser::factory()->create(['username' => 'ana']);

        $this->post(route('admin.login.store'), ['username' => 'ana', 'password' => 'password']);

        $this->assertSame('2026-12-11 15:00:00', $user->refresh()->last_login_at->utc()->format('Y-m-d H:i:s'));

        $activity = Activity::query()->where('event', 'login')->sole();
        $this->assertSame('access', $activity->log_name);
        $this->assertTrue($activity->subject->is($user));
        $this->assertTrue($activity->causer->is($user));
        $this->assertSame(0, Activity::query()->where('event', 'updated')->count());
    }

    public function test_a_failed_attempt_is_logged_with_the_typed_username(): void
    {
        $user = AdminUser::factory()->create(['username' => 'ana']);

        $this->post(route('admin.login.store'), ['username' => 'ana', 'password' => 'mala']);
        $this->post(route('admin.login.store'), ['username' => 'nadie', 'password' => 'mala']);

        $failures = Activity::query()->where('event', 'login_failed')->orderBy('id')->get();

        $this->assertCount(2, $failures);
        $this->assertSame('ana', $failures[0]->getProperty('label'));
        $this->assertTrue($failures[0]->subject->is($user));
        $this->assertNull($failures[0]->causer_id);
        $this->assertSame('nadie', $failures[1]->getProperty('label'));
        $this->assertNull($failures[1]->subject_id);
    }

    public function test_too_many_attempts_are_throttled(): void
    {
        AdminUser::factory()->create(['username' => 'ana']);

        foreach (range(1, 5) as $attempt) {
            $this->post(route('admin.login.store'), ['username' => 'ana', 'password' => 'mala']);
        }

        $this->post(route('admin.login.store'), ['username' => 'ana', 'password' => 'password'])
            ->assertSessionHasErrors('username');

        $this->assertGuest('admin');
    }

    public function test_users_can_logout_and_it_is_logged(): void
    {
        $user = AdminUser::factory()->superAdmin()->create();

        $this->actingAs($user, 'admin')->post(route('admin.logout'))
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('admin');
        $this->assertTrue(Activity::query()->where('event', 'logout')->sole()->causer->is($user));
    }

    public function test_office_sign_ins_are_not_logged_as_admin_ones(): void
    {
        event(new Failed('office', null, ['username' => 'x']));

        $this->assertSame(0, Activity::query()->where('event', 'login_failed')->count());
    }
}
