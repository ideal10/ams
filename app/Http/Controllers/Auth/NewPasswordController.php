<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

class NewPasswordController extends Controller
{
    /**
     * Show the "choose a new password" page.
     */
    public function create(Request $request): Response
    {
        $token = (string) $request->route('token');

        return Inertia::render('auth/ResetPassword', [
            'username' => $this->usernameFromLink((string) $request->query('email'), $token),
            'token' => $token,
        ]);
    }

    /**
     * The mail link carries the account's email; the form shows its username
     * instead. Only filled in when the token is valid for that account, so
     * the page can't be used to look up usernames by email.
     */
    private function usernameFromLink(string $email, string $token): ?string
    {
        $user = filled($email) ? AdminUser::query()->where('email', mb_strtolower(trim($email)))->first() : null;

        return $user !== null && Password::broker('admin_users')->tokenExists($user, $token)
            ? $user->username
            : null;
    }

    /**
     * Reset the password of the account the token was sent to.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $status = Password::broker('admin_users')->reset(
            [
                'username' => mb_strtolower(trim((string) $request->input('username'))),
                ...$request->only('password', 'password_confirmation', 'token'),
            ],
            function (AdminUser $user) use ($request): void {
                $user->forceFill([
                    'password' => (string) $request->input('password'),
                    'must_change_password' => false,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        return $status === Password::PASSWORD_RESET
            ? to_route('admin.login')->with('admin.status', __($status))
            : back()->withInput($request->only('username'))
                ->withErrors(['username' => $this->failureMessage($status)]);
    }

    private function failureMessage(string $status): string
    {
        return $status === Password::INVALID_USER
            ? __('No encontramos ningún usuario con ese nombre.')
            : __($status);
    }
}
