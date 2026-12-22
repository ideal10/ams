<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\IdentityAccount;
use App\Services\Identity\IssuerSettings;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The page the recovery mail links to: choose the central password (at least
 * eight characters), then continue signed in. Opening the link proves the
 * email, so an unverified account becomes verified.
 */
class NewPasswordController extends Controller
{
    private const BROKER = 'identity_accounts';

    public function create(Request $request, string $token): View
    {
        $email = mb_strtolower(trim((string) $request->query('email')));
        $account = $email === '' ? null : IdentityAccount::query()->where('email', $email)->first();

        return view('identity.password.reset', [
            'token' => $token,
            'email' => $email,
            'valid' => $account !== null && Password::broker(self::BROKER)->tokenExists($account, $token),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);

        $resetAccount = null;

        $status = Password::broker(self::BROKER)->reset(
            [
                'email' => mb_strtolower(trim((string) $request->input('email'))),
                ...$request->only('password', 'password_confirmation', 'token'),
            ],
            function (IdentityAccount $account, string $password) use (&$resetAccount): void {
                $account->forceFill([
                    'password' => $password,
                    'email_verified_at' => $account->email_verified_at ?? now(),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($account));
                $resetAccount = $account;
            },
        );

        if ($status !== Password::PASSWORD_RESET || ! $resetAccount instanceof IdentityAccount) {
            return back()->withInput($request->only('email'))
                ->withErrors(['password' => __('El enlace ya no es válido. Pida uno nuevo.')]);
        }

        if (! $resetAccount->is_active) {
            return to_route('identity.login')->with('identity.status', __('Su contraseña quedó guardada.'));
        }

        Auth::guard('identity')->login($resetAccount);
        $request->session()->regenerate();
        $request->session()->put(AuthorizeController::SESSION_AUTH_TIME, now()->getTimestamp());
        $request->session()->put(AuthorizeController::SESSION_JUST_SIGNED_IN, true);
        $resetAccount->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(IssuerSettings::url());
    }
}
